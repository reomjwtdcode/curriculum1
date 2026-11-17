<?php

namespace App\Services\Curriculum\Validation;

use Illuminate\Validation\ValidationException;

class ChecklistPrerequisites
{
    /** Turns the editor's chosen prerequisite subjects and free text into the saved prerequisite text. */
    public function resolve(array $rows): array
    {
        $subjects = collect($rows)->filter(fn ($row) => isset($row['row_key']))->keyBy('row_key');
        $errors = [];
        foreach ($rows as $index => &$row) {
            $structured = array_intersect(['row_key', 'prerequisite_subjects', 'prerequisite_text'], array_keys($row));
            if (! $structured) {
                continue;
            } // Existing records and clients retain their original source text.
            foreach (['row_key', 'prerequisite_subjects', 'prerequisite_text'] as $field) {
                if (! array_key_exists($field, $row)) {
                    $errors["rows.$index.$field"] = 'The prerequisite selection is incomplete. Reload the form and try again.';
                }
            }
            if (count($structured) !== 3) {
                continue;
            }
            $selected = $row['prerequisite_subjects'];
            if (count(array_unique($selected)) !== count($selected)) {
                $errors["rows.$index.prerequisite_subjects"] = 'Choose each prerequisite subject only once.';
            }
            $codes = [];
            foreach ($selected as $key) {
                $subject = $subjects->get($key);
                if (! $subject || $key === $row['row_key'] || $subject['entry_type'] === 'Elective option'
                    || ! $this->isEarlier($subject, $row)) {
                    $errors["rows.$index.prerequisite_subjects"] = 'Choose subjects from an earlier semester in this checklist. '
                        .'Remove missing or ineligible selections.';
                    continue;
                }
                $codes[] = $subject['code'];
            }
            $text = $row['prerequisite_text'];
            $row['prerequisites'] = $codes
                ? implode(', ', $codes).($text !== null && $text !== '' ? '; '.$text : '')
                : $text;
            if (mb_strlen($row['prerequisites'] ?? '') > 2000) {
                $errors["rows.$index.prerequisite_subjects"] = 'Keep the combined prerequisite subjects and text within 2,000 characters.';
            }
        }
        unset($row);
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $rows;
    }

    private function isEarlier(array $subject, array $row): bool
    {
        if (! $subject['year_level'] || ! $subject['semester'] || ! $row['year_level'] || ! $row['semester']) {
            return false;
        }

        return [(int) $subject['year_level'], (int) $subject['semester']] < [(int) $row['year_level'], (int) $row['semester']];
    }
}
