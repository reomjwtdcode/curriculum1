<?php

namespace App\Services\Curriculum\Export;

/**
 * Turns one curriculum's saved subjects into the OAD Checklist layout: year and semester tables,
 * semester totals, the grand total and the elective lists.
 *
 * NSTP rule (OAD Checklist only): NSTP subjects print their units in brackets, e.g. [3], and do not
 * count toward any total. The Program of Study still counts them.
 */
class OadChecklistRows
{
    private const YEARS = [1 => 'FIRST', 2 => 'SECOND', 3 => 'THIRD', 4 => 'FOURTH', 5 => 'FIFTH'];

    private const SEMESTERS = [1 => 'First Semester', 2 => 'Second Semester', 3 => 'Mid Year / Summer'];

    /** Whether a subject is non-credit on the OAD Checklist (NSTP: shown as [3], left out of totals). */
    public static function isNonCredit(?string $code): bool
    {
        return str_starts_with(strtoupper(ltrim((string) $code)), 'NSTP');
    }

    /**
     * @return array{years: list<array{label: string, semesters: list<array>}>, total_units: int|float,
     *               has_missing_units: bool, elective_groups: list<array{label: string, rows: list<array>}>}
     */
    public function build(array $subjects): array
    {
        $checklist = array_values(array_filter($subjects, fn ($row) => ($row['entry_type'] ?? '') !== 'Elective option'));
        usort($checklist, fn ($a, $b) => $this->sortKey($a) <=> $this->sortKey($b));

        $years = [];
        $totalUnits = 0;
        $hasMissing = false;
        foreach ($checklist as $subject) {
            $year = $this->level($subject['year_level'] ?? null);
            $semester = $this->level($subject['semester'] ?? null);
            $years[$year] ??= ['label' => $this->yearLabel($year), 'semesters' => []];
            $years[$year]['semesters'][$semester] ??= [
                'label' => self::SEMESTERS[$semester] ?? 'Unassigned Semester',
                'rows' => [], 'total' => 0, 'has_missing_units' => false,
            ];
            $row = $this->row($subject);
            $years[$year]['semesters'][$semester]['rows'][] = $row;
            if ($row['non_credit']) {
                continue;
            }
            if ($this->missing($subject['units'] ?? null)) {
                $years[$year]['semesters'][$semester]['has_missing_units'] = true;
                $hasMissing = true;

                continue;
            }
            $years[$year]['semesters'][$semester]['total'] += $subject['units'];
            $totalUnits += $subject['units'];
        }
        foreach ($years as &$year) {
            $year['semesters'] = array_values($year['semesters']);
        }
        unset($year);

        return [
            'years' => array_values($years),
            'total_units' => $totalUnits,
            'has_missing_units' => $hasMissing,
            'elective_groups' => $this->electiveGroups($subjects),
        ];
    }

    private function electiveGroups(array $subjects): array
    {
        $groups = [];
        foreach ($subjects as $subject) {
            if (($subject['entry_type'] ?? '') !== 'Elective option') {
                continue;
            }
            $label = ($subject['elective_group'] ?? null) ?: 'Unassigned elective group';
            if (filled($subject['specialization'] ?? null)) {
                $label = $subject['specialization'].': '.$label;
            }
            $groups[$label] ??= ['label' => $label, 'rows' => []];
            $groups[$label]['rows'][] = $this->row($subject);
        }

        return array_values($groups);
    }

    private function row(array $subject): array
    {
        $nonCredit = self::isNonCredit($subject['code'] ?? null);
        $units = $this->missing($subject['units'] ?? null) ? '' : (string) $subject['units'];

        return [
            'code' => $subject['code'] ?? null,
            'title' => $subject['title'] ?? null,
            'units' => $nonCredit && $units !== '' ? '['.$units.']' : $units,
            'prerequisites' => $subject['prerequisites'] ?? null,
            'non_credit' => $nonCredit,
        ];
    }

    private function missing(mixed $units): bool
    {
        return $units === null || $units === '' || ! is_numeric($units);
    }

    /** Unassigned (null, 0, non-numeric) levels sort after every real year or semester. */
    private function level(mixed $value): int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : PHP_INT_MAX;
    }

    private function yearLabel(int $year): string
    {
        return isset(self::YEARS[$year]) ? self::YEARS[$year].' YEAR' : ($year === PHP_INT_MAX ? 'UNASSIGNED YEAR' : 'YEAR '.$year);
    }

    private function sortKey(array $subject): array
    {
        return [$this->level($subject['year_level'] ?? null), $this->level($subject['semester'] ?? null), $subject['position'] ?? $subject['code'] ?? ''];
    }
}
