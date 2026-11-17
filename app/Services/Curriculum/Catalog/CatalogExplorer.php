<?php

namespace App\Services\Curriculum\Catalog;

use App\Services\Curriculum\Approval\ApprovalStatus;
use App\Services\Curriculum\Validation\ChecklistReview;

class CatalogExplorer
{
    public function __construct(
        private readonly ListService $listService,
        private readonly ChecklistReview $checklistReview,
    ) {
    }

    /** Adds names, totals and "latest version" flags to the loaded catalog. */
    public function decorate(array $data): array
    {
        $programs = collect($data['programs'])->keyBy('id');
        $departments = collect($data['departments'])->keyBy('id');
        $colleges = collect($data['colleges'])->keyBy('id');
        $checklist = array_filter($data['subjects'], fn ($s) => ($s['entry_type'] ?? '') !== 'Elective option');
        $subjectCounts = array_count_values(array_column($checklist, 'curriculum_id'));
        // One pass over the subjects. Adding the same way as Collection::sum() (start at 0, `+` each
        // value in order) keeps the totals identical. Scanning every subject once per curriculum was
        // the main cost of the catalog page (cleanup Step 5).
        $unitTotals = [];
        foreach ($checklist as $subject) {
            $unitTotals[$subject['curriculum_id']] = ($unitTotals[$subject['curriculum_id']] ?? 0) + ($subject['units'] ?? null);
        }
        $latest = [];
        foreach ($data['curricula'] as $curriculum) {
            $key = $curriculum['series_id'] ?? $curriculum['program_id'].'|'.$curriculum['effective_year'];
            $latest[$key] = max($latest[$key] ?? 0, $curriculum['version'] ?? 0);
        }
        foreach ($data['curricula'] as &$curriculum) {
            $curriculum['program_departments'] = $programs->get($curriculum['program_id'])['departments'] ?? [];
            $curriculum['base_program_name'] = $programs->get($curriculum['program_id'])['base_program_name'] ?? $curriculum['base_program_name'] ?? null;
            $curriculum['program_name'] = $programs->get($curriculum['program_id'])['name'] ?? 'Unassigned program';
            $curriculum['college_name'] = $colleges->get($curriculum['college_id'])['name'] ?? 'Unassigned college';
            $key = $curriculum['series_id'] ?? $curriculum['program_id'].'|'.$curriculum['effective_year'];
            $curriculum['is_latest'] = ($curriculum['is_proposal'] ?? false) || ($curriculum['version'] !== null && $curriculum['version'] === $latest[$key]);
            $curriculum['subject_count'] = $subjectCounts[$curriculum['id']] ?? 0;
            $curriculum['total_units'] = $unitTotals[$curriculum['id']] ?? 0;
        }
        unset($curriculum);
        $curricula = collect($data['curricula'])->keyBy('id');
        foreach ($data['subjects'] as &$subject) {
            $subject['program_department_ids'] = array_column($programs->get($subject['program_id'])['departments'] ?? [], 'id');
            $subject['approval_status'] = $curricula->get($subject['curriculum_id'])['approval_status'] ?? ApprovalStatus::DRAFT;
            $subject['program_name'] = $programs->get($subject['program_id'])['name'] ?? 'Unassigned program';
            $subject['department_name'] = $departments->get($subject['department_id'])['name'] ?? 'Unassigned department';
            $subject['is_latest'] = $curricula->get($subject['curriculum_id'])['is_latest'] ?? false;
            $subject['is_active'] = $curricula->get($subject['curriculum_id'])['is_active'] ?? false;
            foreach (CatalogComparison::FIELDS as $field => $label) {
                $value = $subject[$field] ?? null;
                $subject['display_fields'][$field] = match ($value) {
                    null => 'Not recorded',
                    '' => '(blank)',
                    default => (string) $value,
                };
            }
        }
        unset($subject);

        return $data;
    }

    /** The subject lines that match the catalog filters. */
    public function filterSubjects(array $subjects, array $filters): array
    {
        $results = [];
        foreach ($subjects as $subject) {
            if (($filters['status'] ?? '') !== '' && ApprovalStatus::of($subject) !== $filters['status']) {
                continue;
            }
            foreach ([
                'college' => 'college_id', 'department' => 'department_id',
                'program' => 'program_id', 'effectiveYear' => 'effective_year',
            ] as $filter => $field) {
                if ($filter === 'department' && ($filters['departmentScope'] ?? 'subject') === 'program') {
                    if (($filters['department'] ?? '') !== '' && ! in_array($filters['department'], $subject['program_department_ids'] ?? [], true)) {
                        continue 2;
                    }
                    continue;
                }
                if (($filters[$filter] ?? '') !== '' && (string) $subject[$field] !== (string) $filters[$filter]) {
                    continue 2;
                }
            }
            if (($filters['scope'] ?? 'all') === 'latest' && $subject['version'] !== null && ! $subject['is_latest']) {
                continue;
            }
            if (($filters['scope'] ?? 'all') === 'active' && ! ($subject['is_active'] ?? false)) {
                continue;
            }
            if (($filters['prefix'] ?? '') !== '' && self::prefix($subject['code']) !== $filters['prefix']) {
                continue;
            }
            $code = trim($filters['code'] ?? '');
            if ($code !== '' && ! str_contains(mb_strtolower($subject['code']), mb_strtolower($code))) {
                continue;
            }
            $keyword = trim($filters['keyword'] ?? '');
            $subject['similar_match'] = false;
            if ($keyword !== '') {
                $exact = ($filters['wholePhrase'] ?? false)
                    ? preg_match('/(?<![\p{L}\p{N}])'.preg_quote($keyword, '/').'(?![\p{L}\p{N}])/iu', $subject['title']) === 1
                    : str_contains(mb_strtolower($subject['title']), mb_strtolower($keyword));
                if (! $exact) {
                    if (($filters['wholePhrase'] ?? false) || ! ($filters['similarSpellings'] ?? false) || ! $this->similarTitle($keyword, $subject['title'])) {
                        continue;
                    }
                    $subject['similar_match'] = true;
                }
            }
            $results[] = $subject;
        }
        usort($results, fn ($a, $b) => [$a['department_name'], $a['code'], -((int) $a['effective_year']), -($a['version'] ?? 0), $a['program_name']]
            <=> [$b['department_name'], $b['code'], -((int) $b['effective_year']), -($b['version'] ?? 0), $b['program_name']]);

        return $results;
    }

    /** The curricula that have matching subjects, sorted as chosen. */
    public function filterCurricula(array $data, array $filters, ?array $subjects = null): array
    {
        $subjects ??= $this->filterSubjects($data['subjects'], $filters);
        $ids = array_unique(array_column($subjects, 'curriculum_id'));
        $curricula = array_values(array_filter($data['curricula'], fn ($c) => in_array($c['id'], $ids, true)));
        return $this->listService->sort($curricula, $filters['sort'] ?? 'name_asc');
    }

    /** The letters before a course number (e.g. "COMSCI" in "COMSCI 1100"). */
    public static function prefix(string $code): string
    {
        return preg_match('/^([^\d]+?)\s*\d/u', trim($code), $matches) ? trim($matches[1], ' -') : trim($code);
    }

    /** The choices for the college, program and other filter dropdowns. */
    public function filterOptions(array $catalog, mixed $college, mixed $program): array
    {
        $programOptions = array_values(array_filter(
            $catalog['programs'],
            fn ($item) => $college === '' || $item['college_id'] === $college,
        ));
        $subjectDepartments = collect($catalog['subjects'])
            ->where('college_id', $college)
            ->pluck('department_id');
        $departmentOptions = array_values(array_filter(
            $catalog['departments'],
            fn ($item) => $college === '' || $item['college_id'] === $college || $subjectDepartments->contains($item['id']),
        ));
        $yearOptions = collect($catalog['curricula'])
            ->filter(fn ($item) => ($college === '' || $item['college_id'] === $college)
                && ($program === '' || $item['program_id'] === $program))
            ->pluck('effective_year')->filter()->unique()->sortDesc()->values();
        $prefixOptions = collect($catalog['subjects'])
            ->map(fn ($subject) => self::prefix($subject['code']))
            ->filter()->unique()->sort()->values();

        return compact('programOptions', 'departmentOptions', 'yearOptions', 'prefixOptions');
    }

    /** One curriculum's subjects grouped by year and semester, with totals, elective options and review notes. */
    public function groupChecklist(array $subjects, string $curriculumId): array
    {
        $selectedSubjects = collect($subjects)->where('curriculum_id', $curriculumId);
        $electiveOptions = $selectedSubjects
            ->filter(fn ($subject) => ($subject['entry_type'] ?? '') === 'Elective option')
            ->groupBy(fn ($subject) => (filled($subject['specialization'] ?? null)
                ? 'Major / Specialization: '.$subject['specialization'].' ? ' : '').($subject['elective_group'] ?: 'Unassigned elective group'));
        $curriculumSubjects = $selectedSubjects
            ->reject(fn ($subject) => ($subject['entry_type'] ?? '') === 'Elective option')
            ->sortBy(fn ($subject) => [
                (int) $subject['year_level'],
                (int) $subject['semester'],
                $subject['position'] ?? $subject['code'],
            ])
            ->groupBy(fn ($subject) => 'Year '.($subject['year_level'] ?? 'unassigned')
                .' - '.((int) ($subject['semester'] ?? 0) === 3 ? 'Mid Year/Summer' : 'Semester '.($subject['semester'] ?? 'unassigned')));
        $semesterSummaries = $curriculumSubjects->map(fn ($items) => [
            'count' => $items->count(),
            'units' => $items->sum('units'),
            'has_missing_units' => $items->contains(fn ($subject) => $subject['units'] === null),
        ]);
        $electiveOptionCount = $electiveOptions->flatten(1)->count();
        $reviewChecks = $this->checklistReview->notes($selectedSubjects->values()->all());

        return compact('curriculumSubjects', 'electiveOptions', 'semesterSummaries', 'electiveOptionCount', 'reviewChecks');
    }

    private function similarTitle(string $query, string $title): bool
    {
        $tokens = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($query), -1, PREG_SPLIT_NO_EMPTY);
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($title), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($tokens as $token) {
            $found = false;
            foreach ($words as $word) {
                // Exact word, or (for words of 5–40 letters) a near spelling: 1 typo allowed, 2 for words of 9+ letters.
                if ($token === $word || (strlen($token) >= 5 && strlen($token) <= 40 && strlen($word) <= 40
                    && levenshtein($token, $word) <= (strlen($token) >= 9 ? 2 : 1))) {
                    $found = true;
                    break;
                }
            }
            if (! $found) {
                return false;
            }
        }

        return $tokens !== [];
    }
}
