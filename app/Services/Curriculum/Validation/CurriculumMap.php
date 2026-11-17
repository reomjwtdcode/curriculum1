<?php

namespace App\Services\Curriculum\Validation;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CurriculumMap
{
    public function __construct(
        private readonly ProgramOutcomes $programOutcomes,
    ) {
    }

    /** Validation rules for the curriculum map. */
    public function rules(): array
    {
        return [
            'curriculumMap' => ['sometimes', 'array:number,title,legend,groups,rows'],
            'curriculumMap.number' => ['nullable', 'string', 'max:32', 'regex:/^[0-9]+(?:\.[0-9]+)*\.?$/D'],
            'curriculumMap.title' => ['nullable', 'string', 'max:255'],
            'curriculumMap.legend' => ['sometimes', 'array', 'max:30'],
            'curriculumMap.legend.*' => ['array:id,code,description'],
            'curriculumMap.legend.*.id' => ['required', 'uuid', 'distinct:ignore_case'],
            'curriculumMap.legend.*.code' => ['nullable', 'string', 'max:8', 'regex:/^\S+$/uD'],
            'curriculumMap.legend.*.description' => ['nullable', 'string', 'max:255'],
            'curriculumMap.groups' => ['sometimes', 'array', 'max:100'],
            'curriculumMap.groups.*' => ['array:id,number,title,parent_id'],
            'curriculumMap.groups.*.id' => ['required', 'uuid', 'distinct:ignore_case'],
            'curriculumMap.groups.*.number' => ['nullable', 'string', 'max:32'],
            'curriculumMap.groups.*.title' => ['nullable', 'string', 'max:255'],
            'curriculumMap.groups.*.parent_id' => ['nullable', 'uuid'],
            'curriculumMap.rows' => ['sometimes', 'array', 'max:500'],
            'curriculumMap.rows.*' => ['array:subject_key,group_id,cells'],
            'curriculumMap.rows.*.subject_key' => ['required', 'uuid', 'distinct:ignore_case'],
            'curriculumMap.rows.*.group_id' => ['nullable', 'uuid'],
            'curriculumMap.rows.*.cells' => ['sometimes', 'array', 'max:100'],
            'curriculumMap.rows.*.cells.*' => ['required', 'uuid'],
        ];
    }

    /** Readable field names for curriculum map validation messages. */
    public function attributes(): array
    {
        return [
            'curriculumMap' => 'curriculum map', 'curriculumMap.number' => 'map section number',
            'curriculumMap.title' => 'map heading', 'curriculumMap.legend' => 'map legend',
            'curriculumMap.legend.*.id' => 'legend reference', 'curriculumMap.legend.*.code' => 'legend symbol',
            'curriculumMap.legend.*.description' => 'legend meaning', 'curriculumMap.groups' => 'map headings',
            'curriculumMap.groups.*.id' => 'heading reference', 'curriculumMap.groups.*.number' => 'heading label',
            'curriculumMap.groups.*.title' => 'map heading', 'curriculumMap.groups.*.parent_id' => 'parent heading',
            'curriculumMap.rows' => 'mapped subjects', 'curriculumMap.rows.*.subject_key' => 'map subject',
            'curriculumMap.rows.*.group_id' => 'subject heading', 'curriculumMap.rows.*.cells' => 'outcome mappings',
            'curriculumMap.rows.*.cells.*' => 'legend selection',
        ];
    }

    /** An empty array means no map; existing snapshots never acquire a fabricated one. */
    public function validate(array $map, array $subjects, array $outcomes, array $objectives, bool $complete = false): array
    {
        $map = Validator::make(['curriculumMap' => $map], $this->rules(), [], $this->attributes())->validate()['curriculumMap'];
        if ($map === []) {
            return [];
        }
        $errors = [];
        foreach (['legend', 'groups', 'rows'] as $list) {
            if (! array_is_list($map[$list] ?? [])) {
                $errors['curriculumMap.'.$list] = 'Provide an ordered list.';
            }
        }
        foreach ($map['rows'] ?? [] as $index => $row) {
            $keys = array_map('strtolower', array_map('strval', array_keys($row['cells'] ?? [])));
            if (count($keys) !== count(array_unique($keys))) {
                $errors['curriculumMap.rows.'.$index.'.cells'] = 'Map an outcome only once per subject.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $map = [
            'number' => trim($map['number'] ?? ''), 'title' => trim($map['title'] ?? ''),
            'legend' => array_map(fn ($item) => ['id' => strtolower($item['id']), 'code' => trim($item['code'] ?? ''),
                'description' => trim($item['description'] ?? '')], $map['legend'] ?? []),
            'groups' => array_map(fn ($group) => [
                'id' => strtolower($group['id']), 'number' => trim($group['number'] ?? ''),
                'title' => trim($group['title'] ?? ''),
                'parent_id' => filled($group['parent_id'] ?? null) ? strtolower($group['parent_id']) : null,
            ], $map['groups'] ?? []),
            'rows' => array_map(fn ($row) => ['subject_key' => strtolower($row['subject_key']),
                'group_id' => filled($row['group_id'] ?? null) ? strtolower($row['group_id']) : null,
                'cells' => array_change_key_case(array_map('strtolower', $row['cells'] ?? []))], $map['rows'] ?? []),
        ];
        if ($complete) {
            foreach (['title' => 'Enter the map heading.', 'legend' => 'Define at least one legend symbol.',
                'groups' => 'Add at least one map heading.', 'rows' => 'Add at least one subject to the map.'] as $field => $message) {
                if ($map[$field] === '' || $map[$field] === []) {
                    $errors['curriculumMap.'.$field] = $message;
                }
            }
        }
        $symbols = [];
        foreach ($map['legend'] as $index => $item) {
            $symbol = mb_strtolower($item['code']);
            if ($symbol !== '' && isset($symbols[$symbol])) {
                $errors['curriculumMap.legend.'.$index.'.code'] = 'Use a different legend symbol.';
            }
            $symbols[$symbol] = true;
            if ($complete && ($item['code'] === '' || $item['description'] === '')) {
                $errors['curriculumMap.legend.'.$index.'.code'] = 'Enter both a symbol and its meaning before submitting.';
            }
        }
        $groups = collect($map['groups'])->keyBy('id');
        foreach ($map['groups'] as $index => $group) {
            $parent = $groups->get($group['parent_id']);
            if ($group['parent_id'] !== null && (! $parent || $parent['parent_id'] !== null || $parent['id'] === $group['id'])) {
                $errors['curriculumMap.groups.'.$index.'.parent_id'] = 'Choose a top-level heading from this map.';
            }
            if ($complete && $group['title'] === '') {
                $errors['curriculumMap.groups.'.$index.'.title'] = 'Enter the heading before submitting.';
            }
        }
        $subjectKeys = [];
        foreach ($subjects as $subject) {
            if (! empty($subject['row_key'])) {
                $key = strtolower($subject['row_key']);
                if (isset($subjectKeys[$key])) {
                    $errors['curriculumMap.rows'] = 'Subject identities must be unique before mapping them.';
                }
                $subjectKeys[$key] = true;
            }
        }
        $columns = $this->columns($outcomes, $objectives);
        $outcomeIds = array_column($columns, 'id');
        if (count($columns) > 100 || count($outcomeIds) !== count(array_unique($outcomeIds)) || in_array('', $outcomeIds, true)) {
            $errors['curriculumMap'] = 'The map supports up to 100 outcomes with distinct references. Reload the editor to prepare the outcome references.';
        }
        if ($complete && $columns === []) {
            $errors['curriculumMap'] = 'Define program outcomes before submitting the map.';
        }
        $legendIds = array_column($map['legend'], 'id');
        foreach ($map['rows'] as $index => $row) {
            if (! isset($subjectKeys[$row['subject_key']])) {
                $errors['curriculumMap.rows.'.$index.'.subject_key'] = 'Choose a subject from this curriculum. The referenced subject may have been removed.';
            }
            if (($row['group_id'] !== null && ! $groups->has($row['group_id'])) || ($complete && $row['group_id'] === null)) {
                $errors['curriculumMap.rows.'.$index.'.group_id'] = 'Assign the subject to a heading in this map.';
            }
            if (array_diff(array_keys($row['cells']), $outcomeIds) || array_diff(array_values($row['cells']), $legendIds)) {
                $errors['curriculumMap.rows.'.$index.'.cells'] = 'Use only outcomes and legend symbols defined in this curriculum.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $map;
    }

    private function columns(array $outcomes, array $objectives): array
    {
        $columns = [];
        foreach ($objectives['sections'] ?? $this->programOutcomes->legacySections($outcomes) as $section) {
            foreach ($outcomes[$section['id']] ?? [] as $row) {
                $columns[] = ['id' => strtolower($row['id'] ?? ''), 'code' => $row['code'] ?? '',
                    'section_id' => $section['id'], 'section' => trim(($section['number'] ?? '').' '.$section['title'])];
            }
        }

        return $columns;
    }

    /** The curriculum map arranged for the catalog page and the PDF (null when none is saved). */
    public function forDisplay(array $map, array $subjects, array $outcomes, array $objectives): ?array
    {
        if ($map === []) {
            return null;
        }
        $subjects = collect($subjects)->keyBy(fn ($row) => strtolower($row['row_key'] ?? ''));
        $legend = collect($map['legend'])->keyBy('id');
        $groups = [];
        foreach ($map['groups'] as $parent) {
            if ($parent['parent_id'] !== null) {
                continue;
            }
            foreach ([$parent, ...array_values(array_filter($map['groups'], fn ($item) => $item['parent_id'] === $parent['id']))] as $group) {
                $rows = [];
                foreach ($map['rows'] as $row) {
                    if ($row['group_id'] !== $group['id']) {
                        continue;
                    }
                    $rows[] = ['title' => $subjects->get($row['subject_key'])['title'] ?? 'Subject not recorded',
                        'values' => array_map(fn ($id) => $legend->get($id)['code'] ?? '', $row['cells'])];
                }
                $groups[] = ['label' => trim($group['number'].' '.($group['title'] ?: 'Untitled heading')),
                    'subheading' => $group['parent_id'] !== null, 'rows' => $rows];
            }
        }
        $unassigned = array_values(array_filter($map['rows'], fn ($row) => $row['group_id'] === null));
        if ($unassigned) {
            $groups[] = ['label' => 'Unassigned subjects', 'subheading' => false,
                'rows' => array_map(fn ($row) => ['title' => $subjects->get($row['subject_key'])['title'] ?? 'Subject not recorded',
                    'values' => array_map(fn ($id) => $legend->get($id)['code'] ?? '', $row['cells'])], $unassigned)];
        }
        $columns = $this->columns($outcomes, $objectives);
        $shortCodes = collect([...array_column($columns, 'code'), ...array_column($map['legend'], 'code')])->every(fn ($code) => mb_strlen($code) <= 2);
        $columnGroups = [];
        foreach (array_chunk($columns, $shortCodes ? 24 : 12) as $chunk) {
            $sections = [];
            foreach ($chunk as $column) {
                $last = array_key_last($sections);
                if ($last !== null && $sections[$last]['id'] === $column['section_id']) {
                    $sections[$last]['span']++;
                } else {
                    $sections[] = ['id' => $column['section_id'], 'label' => $column['section'], 'span' => 1];
                }
            }
            $columnGroups[] = ['columns' => $chunk, 'sections' => $sections];
        }

        return ['heading' => trim($map['number'].' '.($map['title'] ?: 'Curriculum map')),
            'legend' => $map['legend'], 'groups' => $groups, 'column_groups' => $columnGroups];
    }
}
