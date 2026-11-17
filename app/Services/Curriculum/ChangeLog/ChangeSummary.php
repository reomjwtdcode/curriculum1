<?php

namespace App\Services\Curriculum\ChangeLog;

/**
 * What an edit changed, for the change log: subjects added, removed or changed (with the fields), and the other
 * parts of the curriculum that changed. Subjects are matched by their row_key, the key the editor keeps for a row
 * across saves; rows without one fall back to their course code.
 */
class ChangeSummary
{
    private const FIELDS = [
        'code' => 'Catalog code', 'title' => 'Descriptive title', 'units' => 'Units',
        'lecture_units' => 'Lecture units', 'laboratory_units' => 'Laboratory units', 'entry_type' => 'Entry type',
        'elective_group' => 'Elective group', 'specialization' => 'Major / Specialization',
        'year_level' => 'Year level', 'semester' => 'Semester',
        'prerequisites' => 'Prerequisites', 'prerequisite_subjects' => 'Prerequisites',
    ];

    private const SECTIONS = [
        'label' => 'Title', 'effective_year' => 'Effective year',
        'program_objectives' => 'Program educational objectives', 'program_outcomes' => 'Program outcomes',
        'curriculum_map' => 'Curriculum map',
    ];

    /**
     * @return array{added?: list<string>, removed?: list<string>, changed?: list<array{subject: string, fields: list<string>}>,
     *               sections?: list<string>}
     */
    public function between(array $before, array $after): array
    {
        $old = $this->keyed($before['subjects'] ?? []);
        $new = $this->keyed($after['subjects'] ?? []);
        $added = $removed = $changed = [];
        foreach ($new as $key => $row) {
            if (! isset($old[$key])) {
                $added[] = $this->name($row);
                continue;
            }
            $fields = [];
            foreach (self::FIELDS as $field => $label) {
                if ($this->value($old[$key][$field] ?? null) !== $this->value($row[$field] ?? null)) {
                    $fields[$label] = true;
                }
            }
            if ($fields !== []) {
                $changed[] = ['subject' => $this->name($row), 'fields' => array_keys($fields)];
            }
        }
        foreach ($old as $key => $row) {
            if (! isset($new[$key])) {
                $removed[] = $this->name($row);
            }
        }
        $sections = [];
        foreach (self::SECTIONS as $field => $label) {
            [$was, $is] = [$before[$field] ?? null, $after[$field] ?? null];
            // Arrays compare with ==, which ignores key order (a JSON round trip in the database can reorder keys).
            $different = is_array($was) || is_array($is) ? $was != $is : $this->value($was) !== $this->value($is);
            if ($different) {
                $sections[] = $label;
            }
        }

        return array_filter(compact('added', 'removed', 'changed', 'sections'));
    }

    private function keyed(array $rows): array
    {
        $keyed = [];
        foreach (array_values($rows) as $index => $row) {
            $code = mb_strtolower(trim((string) ($row['code'] ?? '')));
            $key = $row['row_key'] ?? ($code !== '' ? 'code:'.$code : 'position:'.$index);
            $keyed[isset($keyed[$key]) ? $key.'#'.$index : $key] = $row;
        }

        return $keyed;
    }

    /** "IT 101 Introduction to Computing", or the title alone for an uncoded row. */
    private function name(array $row): string
    {
        return trim(trim((string) ($row['code'] ?? '')).' '.trim((string) ($row['title'] ?? ''))) ?: 'Untitled subject';
    }

    /** Compares saved values: 3, "3" and "3.0" are the same; null and "" are the same; arrays by content. */
    private function value(mixed $value): string
    {
        if (is_array($value)) {
            return json_encode($value, JSON_THROW_ON_ERROR);
        }
        if (is_numeric($value)) {
            return (string) ($value + 0);
        }

        return trim((string) $value);
    }
}
