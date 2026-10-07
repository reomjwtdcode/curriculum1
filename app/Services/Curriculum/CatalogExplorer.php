<?php

namespace App\Services\Curriculum;

class CatalogExplorer
{
    public function decorate(array $data): array
    {
        $programs = collect($data['programs'])->keyBy('id');
        $departments = collect($data['departments'])->keyBy('id');
        $colleges = collect($data['colleges'])->keyBy('id');
        $checklist = array_filter($data['subjects'], fn ($s) => ($s['entry_type'] ?? '') !== 'Elective option');
        $subjectCounts = array_count_values(array_column($checklist, 'curriculum_id'));
        $latest = [];
        foreach ($data['curricula'] as $curriculum) {
            $key = $curriculum['program_id'].'|'.$curriculum['effective_year'];
            $latest[$key] = max($latest[$key] ?? 0, $curriculum['version'] ?? 0);
        }
        foreach ($data['curricula'] as &$curriculum) {
            $curriculum['program_name'] = $programs->get($curriculum['program_id'])['name'] ?? 'Unassigned program';
            $curriculum['college_name'] = $colleges->get($curriculum['college_id'])['name'] ?? 'Unassigned college';
            $curriculum['is_latest'] = $curriculum['version'] !== null && $curriculum['version'] === $latest[$curriculum['program_id'].'|'.$curriculum['effective_year']];
            $curriculum['subject_count'] = $subjectCounts[$curriculum['id']] ?? 0;
            $curriculum['total_units'] = collect($checklist)->where('curriculum_id', $curriculum['id'])->sum('units');
        }
        unset($curriculum);
        $curricula = collect($data['curricula'])->keyBy('id');
        foreach ($data['subjects'] as &$subject) {
            $subject['program_name'] = $programs->get($subject['program_id'])['name'] ?? 'Unassigned program';
            $subject['department_name'] = $departments->get($subject['department_id'])['name'] ?? 'Unassigned department';
            $subject['is_latest'] = $curricula->get($subject['curriculum_id'])['is_latest'] ?? false;
            $subject['is_active'] = $curricula->get($subject['curriculum_id'])['is_active'] ?? false;
        }
        unset($subject);

        return $data;
    }

    public function filterSubjects(array $subjects, array $filters): array
    {
        $results = [];
        foreach ($subjects as $subject) {
            foreach (['college' => 'college_id', 'department' => 'department_id', 'program' => 'program_id', 'effectiveYear' => 'effective_year'] as $filter => $field) {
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
        usort($results, fn ($a, $b) => [$a['department_name'], $a['code'], -((int) $a['effective_year']), -($a['version'] ?? 0), $a['program_name']] <=> [$b['department_name'], $b['code'], -((int) $b['effective_year']), -($b['version'] ?? 0), $b['program_name']]);

        return $results;
    }

    public function filterCurricula(array $data, array $filters): array
    {
        $subjects = $this->filterSubjects($data['subjects'], $filters);
        $ids = array_unique(array_column($subjects, 'curriculum_id'));
        $curricula = array_values(array_filter($data['curricula'], fn ($c) => in_array($c['id'], $ids, true)));
        usort($curricula, fn ($a, $b) => [$a['program_name'], -((int) $a['effective_year']), -($a['version'] ?? 0)] <=> [$b['program_name'], -((int) $b['effective_year']), -($b['version'] ?? 0)]);

        return $curricula;
    }

    public static function prefix(string $code): string
    {
        return preg_match('/^([^\d]+?)\s*\d/u', trim($code), $matches) ? trim($matches[1], ' -') : trim($code);
    }

    private function similarTitle(string $query, string $title): bool
    {
        $tokens = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($query), -1, PREG_SPLIT_NO_EMPTY);
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($title), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($tokens as $token) {
            $found = false;
            foreach ($words as $word) {
                if ($token === $word || (strlen($token) >= 5 && strlen($token) <= 40 && strlen($word) <= 40 && levenshtein($token, $word) <= (strlen($token) >= 9 ? 2 : 1))) {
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
