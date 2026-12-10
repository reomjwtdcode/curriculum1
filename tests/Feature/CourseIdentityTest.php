<?php

namespace Tests\Feature;

use App\Services\Curriculum\Validation\CourseIdentity;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CourseIdentityTest extends TestCase
{
    private const NUMBER_ERROR = 'The catalog number must be 1 to 7 letters or digits and start with a digit, e.g. 1100 or 1100A, or a roman numeral in capitals, e.g. I or II.';

    public function test_placeholder_slots_remain_separate_and_cannot_be_used_as_course_or_option_codes(): void
    {
        $service = app(CourseIdentity::class);
        $original = [
            ['code' => 'ITELEC 4____', 'title' => 'IT Elective 1', 'entry_type' => 'Elective slot'],
            ['code' => 'ITELEC 4____', 'title' => 'IT Elective 2', 'entry_type' => 'Elective slot'],
        ];
        $this->assertSame($original, $service->validate($original));
        $rows = $service->editorRows('slots', $original);
        $this->assertSame(array_reverse($original), $service->validate(array_reverse($rows), $original, 'slots'));
        foreach (['Checklist course', 'Elective option'] as $type) {
            try {
                $service->validate([[...$rows[0], 'entry_type' => $type]], $original, 'slots');
                $this->fail('A placeholder was accepted as a real course.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('rows.0.code', $exception->errors());
            }
        }
        $this->expectException(ValidationException::class);
        $service->validate([[...$rows[0], 'code' => 'MATH 4____']], $original, 'slots');
    }

    public function test_elective_slots_accept_digits_after_the_underscores_as_in_cengr_44_1(): void
    {
        $service = app(CourseIdentity::class);
        $slots = [
            ['code' => 'CENGR 44_1', 'title' => 'PCS 1', 'entry_type' => 'Elective slot'],
            ['code' => 'CENGR 44_4', 'title' => 'PCS 4', 'entry_type' => 'Elective slot'],
        ];
        $this->assertSame(['prefix' => 'CENGR', 'number' => '44_1', 'suffix' => ''], $service->split('CENGR 44_1'));
        $this->assertSame($slots, $service->validate($slots));
        // Read from a PDF, the number can still be corrected; the prefix stays locked once approved.
        $rows = $service->editorRows('cengr', $slots);
        $this->assertSame('CENGR 44_2', $service->validate([[...$rows[0], 'code' => 'CENGR 44_2']], $slots, 'cengr', lockedIndexes: [])[0]['code']);
        foreach ([
            [[...$slots[0], 'entry_type' => 'Checklist course'], 'only for elective slots'],
            [[...$slots[0], 'entry_type' => 'Elective option'], 'only for elective slots'],
            [[...$slots[0], 'code' => 'CENGR 44_A'], 'only for elective slots'],
            [[...$slots[0], 'code' => 'CENGR 44_1 B'], 'only for elective slots'],
            [[...$slots[0], 'code' => 'CENGR 44_1234567890'], 'only for elective slots'],
            [[...$slots[0], 'code' => 'CENGR 4_5_6'], 'alphabetic prefix'],
        ] as [$row, $message]) {
            try {
                $service->validate([$row]);
                $this->fail('An invalid slot code was accepted: '.$row['code'].' ('.$row['entry_type'].')');
            } catch (ValidationException $exception) {
                $this->assertStringContainsString($message, $exception->errors()['rows.0.code'][0]);
            }
        }
        $this->expectException(ValidationException::class);
        $service->validate([[...$rows[0], 'code' => 'MATH 44_1']], $slots, 'cengr');
    }

    public function test_pathfit_accepts_one_to_seven_characters_without_unlocking_prefixes(): void
    {
        $service = app(CourseIdentity::class);
        $this->assertSame('PATHFIT 1', $service->validate([['code' => 'PATHFIT 1']])[0]['code']);
        $original = [['code' => 'PATHFit 1']];
        $row = $service->editorRows('pathfit-source', $original)[0];
        $this->assertSame('PATHFit 2', $service->validate([[...$row, 'code' => 'PATHFit 2']], $original, 'pathfit-source')[0]['code']);
        $this->assertSame('PATHFit 1100', $service->validate([[...$row, 'code' => 'PATHFit 1100']], $original, 'pathfit-source')[0]['code']);
        foreach (['PATHFIT 12345678', 'PATHFIT 1.5', 'PATHFIT -1'] as $code) {
            try {
                $service->validate([['code' => $code]]);
                $this->fail('Invalid PATHFIT code accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('rows.0.code', $exception->errors());
            }
        }
        $this->expectException(ValidationException::class);
        $service->validate([[...$row, 'code' => 'MATH 1100']], $original, 'pathfit-source');
    }

    public function test_nstp_accepts_one_to_seven_characters_without_unlocking_prefixes(): void
    {
        $service = app(CourseIdentity::class);
        $this->assertSame('NSTP 1', $service->validate([['code' => 'NSTP 1']])[0]['code']);
        $this->assertSame('NSTP 1100', $service->validate([['code' => 'NSTP 1100']])[0]['code']);
        $this->assertSame('NSTP 0010', $service->validate([['code' => 'NSTP 0010']])[0]['code']);
        $original = [['code' => 'Nstp 1']];
        $row = $service->editorRows('nstp-source', $original)[0];
        $this->assertSame('Nstp 2', $service->validate([[...$row, 'code' => 'Nstp 2']], $original, 'nstp-source')[0]['code']);
        $this->assertSame('Nstp 1100', $service->validate([[...$row, 'code' => 'Nstp 1100']], $original, 'nstp-source')[0]['code']);
        $fourDigitSource = [['code' => 'Nstp 1100']];
        $fourDigitRow = $service->editorRows('nstp-four-digit', $fourDigitSource)[0];
        $this->assertSame('Nstp 2', $service->validate([[...$fourDigitRow, 'code' => 'Nstp 2']], $fourDigitSource, 'nstp-four-digit')[0]['code']);
        foreach (['NSTP 12345678', 'NSTP 1.5', 'NSTP -1'] as $code) {
            try {
                $service->validate([['code' => $code]]);
                $this->fail('Invalid NSTP code accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('rows.0.code', $exception->errors());
            }
        }
        $this->expectException(ValidationException::class);
        $service->validate([[...$row, 'code' => 'MATH 1100']], $original, 'nstp-source');
    }

    public function test_all_prefixes_accept_one_to_seven_letters_or_digits_and_preserve_leading_zeros_in_new_and_existing_subjects(): void
    {
        $service = app(CourseIdentity::class);
        foreach (['GEELC', 'COMM', 'MS', 'NSTP', 'PATHFIT'] as $prefix) {
            foreach ([[], [['code' => $prefix.' 1100']]] as $original) {
                foreach (['1', '12', '123', '1234', '0', '00', '001', '0010', '12345', '1234567', '1100A', '4398AB', '1A2'] as $number) {
                    $code = $prefix.' '.$number;
                    $this->assertSame($code, $service->validate([['code' => $code]], $original)[0]['code']);
                }
                foreach (['12345678', '1100ABCD'] as $number) {
                    try {
                        $service->validate([['code' => $prefix.' '.$number]], $original);
                        $this->fail('Invalid catalog number length was accepted.');
                    } catch (ValidationException $exception) {
                        $this->assertSame([self::NUMBER_ERROR], $exception->errors()['rows.0.code']);
                    }
                }
            }
        }
    }

    public function test_only_the_number_can_change_and_source_references_survive_reordering(): void
    {
        $service = app(CourseIdentity::class);
        $original = [['code' => 'COMSCI 1100'], ['code' => 'FTECH 4400B']];
        $rows = $service->editorRows('version-one', $original);
        $rows[0]['code'] = 'COMSCI 1200';
        $rows[1]['code'] = 'FTECH 4401B';
        $saved = $service->validate(array_reverse($rows), $original, 'version-one');
        $this->assertSame(['FTECH 4401B', 'COMSCI 1200'], array_column($saved, 'code'));
        $this->assertArrayNotHasKey('origin_token', $saved[0]);
        $saved[] = ['origin_token' => null, 'code' => 'MATH 1100'];
        $this->assertCount(3, $service->validate($saved, [], 'version-two'));
    }

    public function test_prefix_suffix_invalid_numbers_and_forged_references_are_rejected(): void
    {
        $service = app(CourseIdentity::class);
        $original = [['code' => 'FTECH 4400B']];
        $row = $service->editorRows('version-one', $original)[0];
        // A letter attached to the number is part of the catalog number, so it may change with it.
        $this->assertSame('FTECH 4400C', $service->validate([[...$row, 'code' => 'FTECH 4400C']], $original, 'version-one')[0]['code']);
        $this->assertSame('FTECH 4401', $service->validate([[...$row, 'code' => 'FTECH 4401']], $original, 'version-one')[0]['code']);
        // A letter set apart by a space is still a locked suffix.
        $spaced = [['code' => 'BAFIL 4400 A']];
        $spacedRow = $service->editorRows('spaced-suffix', $spaced)[0];
        $this->assertSame('BAFIL 4401 A', $service->validate([[...$spacedRow, 'code' => 'BAFIL 4401 A']], $spaced, 'spaced-suffix')[0]['code']);
        try {
            $service->validate([[...$spacedRow, 'code' => 'BAFIL 4400 B']], $spaced, 'spaced-suffix');
            $this->fail('A spaced letter suffix was changed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rows.0.code', $exception->errors());
        }
        foreach ([
            [...$row, 'code' => 'MATH 4400B'],
            [...$row, 'code' => 'FTECH 44.1B'], [...$row, 'code' => 'FTECH -1B'], [...$row, 'code' => 'FTECH 4400BCDE'],
            [...$row, 'origin_token' => 'forged'],
            [...$service->editorRows('another-version', $original)[0]],
        ] as $invalid) {
            try {
                $service->validate([$invalid], $original, 'version-one');
                $this->fail('Invalid subject identity was accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('rows.0.code', $exception->errors());
            }
        }
        $this->expectException(ValidationException::class);
        $service->validate([$row, $row], $original, 'version-one');
    }

    public function test_new_subjects_accept_a_letter_at_the_end_of_the_catalog_number(): void
    {
        $service = app(CourseIdentity::class);
        $this->assertSame('COMSCI 1100A', $service->validate([['code' => 'COMSCI 1100A']])[0]['code']);
        $this->assertSame('TFTEC 4398B', $service->validate([['origin_token' => null, 'code' => 'TFTEC 4398B']], [], 'version-two')[0]['code']);
    }

    public function test_only_the_listed_source_rows_keep_their_prefix_locked(): void
    {
        $service = app(CourseIdentity::class);
        $original = [['code' => 'ENTREF 1105'], ['code' => 'COMSCI 1100'], ['code' => 'PATHFIT I']];
        $rows = $service->editorRows('draft', $original);
        // Row 1 is approved; rows 0 and 2 are not, so the misread ENTREF can be corrected.
        $saved = $service->validate([[...$rows[0], 'code' => 'ENTREP 1105'], $rows[1], $rows[2]], $original, 'draft', lockedIndexes: [1]);
        $this->assertSame(['ENTREP 1105', 'COMSCI 1100', 'PATHFIT I'], array_column($saved, 'code'));
        $this->assertSame('ENTREP 1105', $service->validate([[...$rows[0], 'code' => 'ENTREP 1105']], $original, 'draft', lockedIndexes: [])[0]['code']);
        $this->assertSame('PATHFIT II', $service->validate([[...$rows[2], 'code' => 'PATHFIT II']], $original, 'draft', lockedIndexes: [1])[0]['code']);
        foreach ([
            [[...$rows[1], 'code' => 'MATH 1100'], 'rows.0.code', 'locked'],
            [[...$rows[0], 'code' => 'ENTREP'], 'rows.0.code', 'catalog number'],
            [[...$rows[0], 'code' => 'ENTREP 11.5'], 'rows.0.code', 'catalog number'],
            [[...$rows[2], 'code' => 'PATHFIT IIII'], 'rows.0.code', 'alphabetic prefix'],
        ] as [$row, $field, $message]) {
            try {
                $service->validate([$row], $original, 'draft', lockedIndexes: [1]);
                $this->fail('An invalid code was accepted: '.$row['code']);
            } catch (ValidationException $exception) {
                $this->assertStringContainsString($message, $exception->errors()[$field][0]);
            }
        }
    }

    public function test_nonstandard_source_codes_are_preserved_and_new_codes_need_both_parts(): void
    {
        $service = app(CourseIdentity::class);
        $original = [['code' => 'AGRIC 4400A/4401A']];
        $row = $service->editorRows('one', $original)[0];
        $this->assertSame('AGRIC 4400A/4401A', $service->validate([$row], $original, 'one')[0]['code']);
        $this->expectException(ValidationException::class);
        $service->validate([['code' => 'MATH']]);
    }

    public function test_roman_numeral_catalog_numbers_split_and_validate_like_any_other(): void
    {
        $service = app(CourseIdentity::class);
        $this->assertSame(['prefix' => 'NSTP', 'number' => 'I', 'suffix' => ''], $service->split('NSTP I'));
        $this->assertSame(['prefix' => 'NSTP', 'number' => 'II', 'suffix' => ''], $service->split('NSTP II'));
        $this->assertSame(['prefix' => 'Nstp', 'number' => 'XXXVIII', 'suffix' => ''], $service->split('Nstp XXXVIII'));
        $this->assertSame(['prefix' => 'GE ELEC', 'number' => 'IV', 'suffix' => ''], $service->split('GE ELEC IV'));
        foreach (['NSTPI', 'CIVIL', 'NSTP', 'NSTP i', 'NSTP IIII', 'NSTP VV', 'NSTP XL', 'NSTP IL', 'NSTP IA', 'NSTP I A'] as $code) {
            $this->assertNull($service->split($code), $code);
        }
        // Digit codes split exactly as before.
        $this->assertSame(['prefix' => 'BAFIL', 'number' => '4400', 'suffix' => ' A'], $service->split('BAFIL 4400 A'));
        $this->assertSame(['prefix' => 'FTECH', 'number' => '4400B', 'suffix' => ''], $service->split('FTECH 4400B'));
        $this->assertSame(['prefix' => 'CENGR', 'number' => '44_1', 'suffix' => ''], $service->split('CENGR 44_1'));
        // New subjects may use one.
        $this->assertSame('NSTP III', $service->validate([['code' => 'NSTP III']])[0]['code']);
        $this->assertSame('NSTP III', $service->validate([['origin_token' => null, 'code' => 'NSTP III']], [], 'version-two')[0]['code']);
        // An approved NSTP I (no lockedIndexes = all locked): number free, prefix locked.
        $original = [['code' => 'NSTP I']];
        $row = $service->editorRows('fish', $original)[0];
        $this->assertSame('NSTP II', $service->validate([[...$row, 'code' => 'NSTP II']], $original, 'fish')[0]['code']);
        $this->assertSame('NSTP 1100', $service->validate([[...$row, 'code' => 'NSTP 1100']], $original, 'fish')[0]['code']);
        foreach ([[[...$row, 'code' => 'MATH I'], 'locked'], [['code' => 'NSTP i'], 'alphabetic prefix'], [['code' => 'NSTP IIII'], 'alphabetic prefix']] as [$input, $message]) {
            try {
                $service->validate([$input], isset($input['origin_token']) ? $original : [], isset($input['origin_token']) ? 'fish' : '');
                $this->fail('Accepted: '.$input['code']);
            } catch (ValidationException $exception) {
                $this->assertStringContainsString($message, $exception->errors()['rows.0.code'][0]);
            }
        }
    }

    public function test_the_editor_and_the_number_box_use_the_server_pattern(): void
    {
        $js = file_get_contents(base_path('public/js/entry/course-code.js'));
        $this->assertStringContainsString("'".CourseIdentity::ROMAN_NUMBER."'", $js);
        $this->assertStringContainsString("'".CourseIdentity::CATALOG_NUMBER."'", $js);
        $this->assertStringContainsString("'".CourseIdentity::NUMBER_ERROR."'", $js);
        $this->assertStringContainsString(
            'pattern="'.CourseIdentity::CATALOG_NUMBER.'"',
            file_get_contents(resource_path('views/curriculum/shared/entry/partials/subject-row.blade.php')),
        );
    }

    public function test_unusual_source_codes_can_be_replaced_by_a_valid_code_even_in_an_approved_version(): void
    {
        $service = app(CourseIdentity::class);
        // Misread from PDFs: a stray space in "CENGR 44_4", OCR damage in "ENSCI 1100".
        $original = [
            ['code' => 'CENGR 44 _4', 'title' => 'PCS 4', 'entry_type' => 'Elective slot'],
            ['code' => 'EN 5CI 1100', 'title' => 'Science, Technology, and Society', 'entry_type' => 'Checklist course'],
        ];
        $rows = $service->editorRows('unusual', $original);
        // No lockedIndexes: every source row is locked, as in a proposal based on an approved curriculum.
        $this->assertSame(['CENGR 44 _4', 'EN 5CI 1100'], array_column($service->validate($rows, $original, 'unusual'), 'code'));
        $saved = $service->validate([[...$rows[0], 'code' => 'CENGR 44_4'], [...$rows[1], 'code' => 'ENSCI 1100']], $original, 'unusual');
        $this->assertSame(['CENGR 44_4', 'ENSCI 1100'], array_column($saved, 'code'));
        foreach ([
            [[...$rows[0], 'code' => 'CENGR 44 _5'], 'unusual format'],
            [[...$rows[1], 'code' => 'ENSCI'], 'unusual format'],
            [[...$rows[1], 'code' => 'ENSCI 12345678'], 'catalog number'],
            [[...$rows[1], 'code' => 'ENSCI 44_1'], 'only for elective slots'],
        ] as [$row, $message]) {
            try {
                $service->validate([$row], $original, 'unusual');
                $this->fail('An invalid replacement was accepted: '.$row['code']);
            } catch (ValidationException $exception) {
                $this->assertStringContainsString($message, $exception->errors()['rows.0.code'][0]);
            }
        }
    }
}
