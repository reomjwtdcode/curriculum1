<?php

namespace App\Services\Curriculum\Validation;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

class CourseIdentity
{
    /** A roman numeral from I to XXXIX in capitals, never empty. Same as ROMAN_NUMBER_PATTERN in public/js/entry/course-code.js. */
    public const ROMAN_NUMBER = '(?=[IVX])X{0,3}(?:IX|IV|V?I{0,3})';

    /**
     * A catalog number: 1 to 7 letters or digits starting with a digit, or a roman numeral. Same as
     * CATALOG_NUMBER_PATTERN in public/js/entry/course-code.js and the number box's pattern in subject-row.blade.php.
     */
    public const CATALOG_NUMBER = '[0-9][A-Za-z0-9]{0,6}|'.self::ROMAN_NUMBER;

    public const NUMBER_ERROR = 'The catalog number must be 1 to 7 letters or digits and start with a digit, e.g. 1100 or 1100A, or a roman numeral in capitals, e.g. I or II.';

    /** Same text as UNUSUAL_CODE_ERROR in public/js/entry/course-code.js. */
    public const UNUSUAL_CODE_ERROR = 'This source code has an unusual format. Keep it as printed, or replace it with an alphabetic prefix and a catalog number.';

    /** Rows for the editor, each with an encrypted token that remembers which saved subject it came from. */
    public function editorRows(string $recordId, array $rows): array
    {
        return array_map(fn ($row, $index) => [
            ...$row,
            'origin_token' => Crypt::encryptString(json_encode(['record' => $recordId, 'index' => $index], JSON_THROW_ON_ERROR)),
        ], $rows, array_keys($rows));
    }

    /**
     * Splits a course code into its letters, number and suffix (null if it is not a valid code). A letter attached to
     * the number belongs to the number ("4398A"); only letters after a space are a separate, locked suffix ("4400 A").
     * An elective slot's placeholder number has one run of underscores, with digits before and/or after it
     * ("4____", "44_1"). The number may also be a roman numeral in capitals after a space, with nothing after it
     * ("NSTP I", "NSTP II"). Same rule as splitCourseCode() in public/js/entry/course-code.js.
     */
    public function split(string $code): ?array
    {
        if (preg_match('/^([A-Za-z][A-Za-z ]*?)\s*([0-9]*_+[0-9]*|[0-9][A-Za-z0-9]*)(\s*[A-Za-z]*)$/D', $code, $parts)) {
            return ['prefix' => trim($parts[1]), 'number' => $parts[2], 'suffix' => $parts[3]];
        }
        if (preg_match('/^([A-Za-z][A-Za-z ]*?) +('.self::ROMAN_NUMBER.')$/D', $code, $parts)) {
            return ['prefix' => trim($parts[1]), 'number' => $parts[2], 'suffix' => ''];
        }

        return null;
    }

    /**
     * Resolve editor references against trusted source rows, never browser-supplied prefixes.
     *
     * $lockedIndexes lists the source rows whose alphabetic prefix and spaced suffix are locked (subjects already in
     * an approved version, see RevisionService::prefixLockedIndexes); null locks every source row. Other source rows
     * may change their whole code, as long as it is still a prefix and a catalog number. A source code with an
     * unusual format (e.g. "CENGR 44 _4") is kept as printed unless it is replaced by a valid code, locked or not.
     */
    public function validate(
        mixed $rows,
        array $original = [],
        string $recordId = '',
        bool $unfinished = false,
        ?array $lockedIndexes = null,
    ): mixed {
        if (! is_array($rows)) {
            return $rows;
        }
        $errors = [];
        $seen = [];
        $originalKeys = [];
        foreach ($original as $sourceIndex => $source) {
            if (isset($source['row_key'])) {
                $originalKeys[$source['row_key']] = $sourceIndex;
            }
        }
        foreach ($rows as $index => &$row) {
            if (! is_array($row)) {
                continue;
            }
            $sourceIndex = array_key_exists('origin_token', $row) ? null : (isset($original[$index]) ? $index : null);
            if (array_key_exists('origin_token', $row) && $row['origin_token'] !== null) {
                try {
                    $reference = json_decode(Crypt::decryptString($row['origin_token']), true, 512, JSON_THROW_ON_ERROR);
                    if (($reference['record'] ?? null) !== $recordId || ! is_int($reference['index'] ?? null)
                        || ! isset($original[$reference['index']])) {
                        throw new \RuntimeException('Invalid subject reference.');
                    }
                    $sourceIndex = $reference['index'];
                } catch (\Throwable) {
                    $errors["rows.$index.code"] = 'The subject identity could not be verified. Reload the editor and try again.';
                }
            }
            unset($row['origin_token']);
            $parts = is_string($row['code'] ?? null) ? $this->split($row['code']) : null;
            $placeholder = $parts !== null && str_contains($parts['number'], '_');
            if ($placeholder && (($row['entry_type'] ?? '') !== 'Elective slot'
                || strlen($parts['number']) > 12 || $parts['suffix'] !== '')) {
                $errors["rows.$index.code"] = 'Placeholder codes are only for elective slots. '
                    .'Use up to 12 digits and underscores, such as ITELEC 4____ or CENGR 44_1.';
            }
            if (! $unfinished && $parts !== null && ! $placeholder && ! preg_match('/^(?:'.self::CATALOG_NUMBER.')$/D', $parts['number'])) {
                $errors["rows.$index.code"] = self::NUMBER_ERROR;
            }
            if (isset($row['row_key'], $originalKeys[$row['row_key']])) {
                $expected = $originalKeys[$row['row_key']];
                if ($sourceIndex !== null && $sourceIndex !== $expected) {
                    $errors["rows.$index.code"] = 'The existing subject reference does not match its identity.';
                }
                $sourceIndex = $expected;
            }
            if ($sourceIndex !== null) {
                if (isset($seen[$sourceIndex])) {
                    $errors["rows.$index.code"] = 'The same existing subject was referenced twice. Add a new subject separately.';
                }
                $seen[$sourceIndex] = true;
                $before = $original[$sourceIndex]['code'];
                $beforeParts = $this->split($before);
                $after = $row['code'] ?? '';
                $afterParts = is_string($after) ? $this->split($after) : null;
                $locked = $lockedIndexes === null || in_array($sourceIndex, $lockedIndexes, true);
                if ($beforeParts === null) {
                    // An unusual code has no readable prefix to lock: it stays as printed or becomes a valid code.
                    if ($after !== $before && $afterParts === null) {
                        $errors["rows.$index.code"] = self::UNUSUAL_CODE_ERROR;
                    }
                } elseif ($afterParts === null
                    || ($locked && ($beforeParts['prefix'] !== $afterParts['prefix'] || $beforeParts['suffix'] !== $afterParts['suffix']))) {
                    $errors["rows.$index.code"] = $locked
                        ? 'The existing alphabetic prefix and letter suffix are locked. Only the catalog number may change.'
                        : 'Enter an alphabetic prefix and a catalog number that starts with a digit.';
                }
            } elseif (! $unfinished && $recordId === '' && ! empty($row['code']) && is_string($row['code']) && $this->split($row['code']) === null) {
                $errors["rows.$index.code"] = 'Enter an alphabetic prefix and a catalog number that starts with a digit, in separate fields.';
            } elseif (! $unfinished && $recordId !== '' && $sourceIndex === null && ! isset($errors["rows.$index.code"])
                && (! is_string($row['code'] ?? null) || $this->split($row['code']) === null)) {
                $errors["rows.$index.code"] = 'New subjects need an alphabetic prefix and a catalog number that starts with a digit.';
            }
        }
        unset($row);
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $rows;
    }
}
