<?php

namespace App\Services\Curriculum\Catalog;

class CatalogComparison
{
    public const FIELDS = [
        'code' => 'Catalog code', 'title' => 'Descriptive title', 'units' => 'Units',
        'lecture_units' => 'Lecture units', 'laboratory_units' => 'Laboratory units',
        'entry_type' => 'Entry type', 'elective_group' => 'Elective group', 'specialization' => 'Major / Specialization',
        'year_level' => 'Year level', 'semester' => 'Semester', 'prerequisites' => 'Prerequisites',
        'prerequisite_units' => 'Prerequisite units', 'class_type' => 'Class type', 'lab_type' => 'Laboratory type',
    ];

    /** The key that matches the same subject across versions. */
    public static function identity(array $subject): string
    {
        if (! empty($subject['identity'])) {
            return 'identity:'.$subject['identity'];
        }
        $code = trim($subject['code']);

        // Uncoded subjects are never automatically paired by their title.
        return $code === '' ? 'record:'.$subject['id'] : 'code:'.mb_strtolower(preg_replace('/\s+/u', ' ', $code));
    }

    /** The added, removed and changed subjects between two curricula. */
    public function compare(array $left, array $right): array
    {
        $leftGroups = collect($left)->groupBy(fn ($s) => self::identity($s));
        $rightGroups = collect($right)->groupBy(fn ($s) => self::identity($s));
        $keys = $leftGroups->keys()->merge($rightGroups->keys())->unique()->sort();
        $rows = [];
        $counts = ['added' => 0, 'removed' => 0, 'changed' => 0, 'same' => 0, 'ambiguous' => 0];
        foreach ($keys as $key) {
            $a = $leftGroups->get($key, collect());
            $b = $rightGroups->get($key, collect());
            $differences = [];
            if ($a->count() > 1 || $b->count() > 1) {
                $state = 'ambiguous';
            } elseif ($a->isEmpty()) {
                $state = 'added';
            } elseif ($b->isEmpty()) {
                $state = 'removed';
            } else {
                foreach (self::FIELDS as $field => $label) {
                    if ($this->value($a->first()[$field] ?? null) !== $this->value($b->first()[$field] ?? null)) {
                        $differences[$field] = $label;
                    }
                }
                $state = $differences === [] ? 'same' : 'changed';
            }
            $counts[$state]++;
            $rows[] = ['key' => $key, 'state' => $state, 'left' => $a->all(), 'right' => $b->all(), 'differences' => $differences];
        }

        return compact('rows', 'counts');
    }

    /** How one subject changed across all versions it appears in. */
    public function history(array $subjects, string $identity): array
    {
        $records = array_values(array_filter($subjects, fn ($s) => self::identity($s) === $identity));
        usort($records, fn ($a, $b) => [$a['program_name'], -((int) $a['effective_year']), -($a['version'] ?? 0)]
            <=> [$b['program_name'], -((int) $b['effective_year']), -($b['version'] ?? 0)]);
        $differences = [];
        foreach (self::FIELDS as $field => $label) {
            $values = array_unique(array_map(fn ($s) => $this->value($s[$field] ?? null), $records));
            if (count($values) > 1) {
                $differences[$field] = $label;
            }
        }

        return compact('records', 'differences');
    }

    private function value(mixed $value): string
    {
        // Numeric DB values may be strings; null stays distinct from empty text.
        // Case, punctuation and whitespace are intentionally retained.
        return $value === null ? "\0missing" : (string) $value;
    }
}
