<?php

namespace App\Services\Curriculum\Validation;

class ChecklistReview
{
    /** Report source observations without correcting extracted values or inferring relationships. */
    public function notes(array $rows): array
    {
        $codes = array_fill_keys(array_map(fn ($row) => $this->code($row['code'] ?? ''), $rows), true);
        $notes = [];
        foreach ($rows as $index => $row) {
            $messages = [];
            if (trim($row['title'] ?? '') === '' || trim($row['code'] ?? '') === '') {
                $messages[] = 'Fill in the missing catalog code or descriptive title.';
            }
            $units = [$row['lecture_units'] ?? null, $row['laboratory_units'] ?? null, $row['units'] ?? null];
            $valid = count(array_filter($units, fn ($value) => $value !== null
                && preg_match('/^[0-9]{1,2}$/D', (string) $value) && (int) $value <= 12)) === 3;
            if (! $valid) {
                $messages[] = 'Check missing or invalid unit values. Original cells retained; enter 0 explicitly when appropriate.';
            } elseif ((int) $units[0] + (int) $units[1] !== (int) $units[2]) {
                $messages[] = "Lecture ({$units[0]}) plus laboratory ({$units[1]}) units differ from the entered total ({$units[2]}). "
                    .'Verify against the source; values retained.';
            }
            if (($row['entry_type'] ?? '') !== 'Elective option' && (empty($row['year_level']) || empty($row['semester']))) {
                $messages[] = 'Assign the missing year and semester.';
            }
            preg_match_all('/\b(?:[A-Za-z]{2,}\s*\d{4}|(?:PATHFIT|NSTP)\s*\d)(?:[A-Za-z])?\b/i', $row['prerequisites'] ?? '', $matches);
            foreach (array_unique(array_map($this->code(...), $matches[0])) as $reference) {
                if (! isset($codes[$reference])) {
                    $messages[] = "Prerequisite $reference was not found in this checklist. Verify the source; it may be an external requirement.";
                }
            }
            $placement = ($row['entry_type'] ?? '') === 'Elective option'
                ? implode(' / ', array_filter(['Elective options', $row['specialization'] ?? null, $row['elective_group'] ?? 'Unassigned group']))
                : 'Year '.($row['year_level'] ?? '?').' / '.((int) ($row['semester'] ?? 0) === 3
                    ? 'Mid Year/Summer' : 'Semester '.($row['semester'] ?? '?'));
            foreach ($messages as $message) {
                $notes[] = [
                    'page' => $row['source_page'] ?? null,
                    'row_index' => $index,
                    'code' => $row['code'] ?? '',
                    'year_level' => $row['year_level'] ?? null,
                    'semester' => $row['semester'] ?? null,
                    'anchor' => isset($row['id']) ? 'course-'.hash('sha256', (string) $row['id']) : null,
                    'message' => (($row['code'] ?? '') ?: 'Unnamed course')." — $placement: $message",
                ];
            }
        }

        return $notes;
    }

    private function code(string $code): string
    {
        return strtoupper(preg_replace('/\s+/', '', $code));
    }
}
