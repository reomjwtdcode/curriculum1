<?php

namespace App\Services\Curriculum\Validation;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ProgramOutcomes
{
    // Read earlier saved snapshots without rewriting their source values.
    public const LEGACY_GROUPS = [
        'all_programs' => 'Program outcomes common to all programs',
        'ite_disciplines' => 'Program outcomes common to ITE disciplines',
        'program_specific' => 'Program outcomes specific to',
    ];

    /** Validation rules for program outcomes. */
    public function rules(): array
    {
        return [
            ...$this->objectiveRules(),
            'programOutcomes' => ['sometimes', 'array', 'max:100'],
            'programOutcomes.*' => ['array', 'max:100', function ($attribute, $value, $fail) {
                if (is_array($value) && ! array_is_list($value)) {
                    $fail('Provide outcomes as an ordered list.');
                }
            }],
            'programOutcomes.*.*' => ['array:id,code,statement,description,peo_ids'],
            'programOutcomes.*.*.id' => ['sometimes', 'required', 'uuid'],
            'programOutcomes.*.*.code' => ['nullable', 'string', 'max:16', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/'],
            'programOutcomes.*.*.description' => ['nullable', 'string', 'max:4000'],
            'programOutcomes.*.*.statement' => ['nullable', 'string', 'max:4000'],
            'programOutcomes.*.*.peo_ids' => ['sometimes', 'array', 'max:100'],
            'programOutcomes.*.*.peo_ids.*' => ['required', 'uuid'],
        ];
    }

    private function objectiveRules(): array
    {
        return [
            'programObjectives' => ['sometimes', 'array:number,title,introduction,outcome_introduction,outcome_number,items,sections'],
            'programObjectives.outcome_number' => ['nullable', 'string', 'max:32', 'regex:/^[0-9]+(?:\.[0-9]+)*\.?$/D'],
            'programObjectives.number' => ['nullable', 'string', 'max:32', 'regex:/^[0-9]+(?:\.[0-9]+)*\.?$/D'],
            'programObjectives.title' => ['nullable', 'string', 'max:255'],
            'programObjectives.introduction' => ['nullable', 'string', 'max:4000'],
            'programObjectives.outcome_introduction' => ['nullable', 'string', 'max:4000'],
            'programObjectives.items' => ['sometimes', 'array', 'max:100', function ($attribute, $value, $fail) {
                if (is_array($value) && ! array_is_list($value)) {
                    $fail('Provide PEOs as an ordered list.');
                }
            }],
            'programObjectives.items.*' => ['array:id,description'],
            'programObjectives.items.*.id' => ['required', 'uuid', 'distinct:ignore_case'],
            'programObjectives.items.*.description' => ['nullable', 'string', 'max:4000'],
            'programObjectives.sections' => ['sometimes', 'array', 'max:100', function ($attribute, $value, $fail) {
                if (is_array($value) && ! array_is_list($value)) {
                    $fail('Provide outcome sections as an ordered list.');
                }
            }],
            'programObjectives.sections.*' => ['array:id,number,title'],
            'programObjectives.sections.*.id' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9][a-z0-9_-]*$/D', 'distinct:strict'],
            'programObjectives.sections.*.number' => ['nullable', 'string', 'max:32', 'regex:/^[0-9]+(?:\.[0-9]+)*\.?$/D'],
            'programObjectives.sections.*.title' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** Checks and cleans the Program Educational Objectives. */
    public function validateObjectives(mixed $objectives): array
    {
        $validated = Validator::make(['programObjectives' => $objectives], $this->objectiveRules(), [], $this->attributes())->validate()['programObjectives'];

        $objectives = [
            'introduction' => trim($validated['introduction'] ?? ''),
            'outcome_introduction' => trim($validated['outcome_introduction'] ?? ''),
            'items' => array_map(static fn ($item) => [
                'id' => strtolower($item['id']), 'description' => trim($item['description'] ?? ''),
            ], $validated['items'] ?? []),
        ];
        if (array_key_exists('outcome_number', $validated)) {
            $objectives['outcome_number'] = trim($validated['outcome_number'] ?? '');
        }
        if (array_key_exists('number', $validated)) {
            $objectives['number'] = trim($validated['number'] ?? '');
        }
        if (array_key_exists('title', $validated)) {
            $objectives['title'] = trim($validated['title'] ?? '');
        }
        if (array_key_exists('sections', $validated)) {
            $objectives['sections'] = array_map(static fn ($section) => [
                'id' => $section['id'], 'number' => trim($section['number'] ?? ''), 'title' => trim($section['title'] ?? ''),
            ], $validated['sections']);
        }

        return $objectives;
    }

    /** Checks and cleans the program outcomes; with $complete (before submitting) nothing may be left empty and outcomes must link to objectives. */
    public function validate(mixed $outcomes, bool $complete = false, array $objectives = []): array
    {
        $validated = Validator::make(['programOutcomes' => $outcomes], $this->rules(), [], $this->attributes())->validate()['programOutcomes'];
        $objectives = $this->validateObjectives($objectives);
        $objectiveIds = array_column($objectives['items'], 'id');
        $sections = $objectives['sections'] ?? $this->legacySections($validated);
        $sectionIds = array_column($sections, 'id');
        $groups = [];
        $errors = [];
        $outcomeIds = [];
        if ($complete && array_key_exists('title', $objectives) && $objectives['title'] === '') {
            $errors['programObjectives.title'] = 'Enter the PEO section heading before submitting.';
        }
        if ($complete && $objectiveIds === []) {
            $errors['programObjectives.items'] = 'Add at least one Program Educational Objective before submitting.';
        }
        foreach ($objectives['items'] as $index => $objective) {
            if ($complete && $objective['description'] === '') {
                $errors['programObjectives.items.'.$index.'.description'] = 'Enter the PEO description before submitting.';
            }
        }
        if ($complete && $sections === []) {
            $errors['programObjectives.sections'] = 'Add at least one outcome section before submitting.';
        }
        foreach (array_keys($validated) as $key) {
            if (! in_array((string) $key, $sectionIds, true)) {
                $errors['programOutcomes.'.$key] = 'These outcomes must belong to a section defined in this curriculum.';
            }
        }
        $objectiveNumber = rtrim($objectives['number'] ?? '', '.');
        $numbers = $objectiveNumber !== '' ? [$objectiveNumber => true] : [];
        $outcomeNumber = rtrim($objectives['outcome_number'] ?? '', '.');
        if ($outcomeNumber !== '' && isset($numbers[$outcomeNumber])) {
            $errors['programObjectives.outcome_number'] = 'Use a different section number.';
        }
        if ($outcomeNumber !== '') {
            $numbers[$outcomeNumber] = true;
        }
        foreach ($sections as $sectionIndex => $section) {
            $key = $section['id'];
            $label = $section['title'] !== '' ? $section['title'] : 'this section';
            if ($complete && $section['title'] === '') {
                $errors['programObjectives.sections.'.$sectionIndex.'.title'] = 'Enter the outcome section heading before submitting.';
            }
            $number = rtrim($section['number'], '.');
            if ($number !== '' && isset($numbers[$number])) {
                $errors['programObjectives.sections.'.$sectionIndex.'.number'] = 'Use a different section number.';
            }
            $numbers[$number] = true;
            $groups[$key] = [];
            $codes = [];
            $rows = $validated[$key] ?? [];
            if ($complete && $rows === []) {
                $errors['programOutcomes.'.$key] = 'Add at least one outcome to '.$label.' before submitting.';
            }
            foreach ($rows as $index => $row) {
                $code = trim($row['code'] ?? '');
                $description = trim($row['description'] ?? '');
                $statement = trim($row['statement'] ?? '');
                $links = array_map('strtolower', $row['peo_ids'] ?? []);
                $field = 'programOutcomes.'.$key.'.'.$index;
                if ($complete && $code === '') {
                    $errors[$field.'.code'] = 'Enter an outcome code before submitting.';
                }
                if ($complete && $statement === '') {
                    $errors[$field.'.statement'] = 'Enter the program outcome statement before submitting.';
                }
                if ($complete && $links === []) {
                    $errors[$field.'.peo_ids'] = 'Check at least one PEO relationship for this outcome before submitting.';
                }
                if (array_diff($links, $objectiveIds)) {
                    $errors[$field.'.peo_ids'] = 'Choose PEOs defined in this curriculum. A referenced PEO may have been removed.';
                } elseif (count($links) !== count(array_unique($links))) {
                    $errors[$field.'.peo_ids'] = 'A PEO can be checked only once for each outcome.';
                }
                $identity = mb_strtolower($code);
                if ($code !== '' && isset($codes[$identity])) {
                    $errors[$field.'.code'] = 'Use a different outcome code within this section.';
                }
                $codes[$identity] = true;
                $groups[$key][] = ['code' => $code];
                if (array_key_exists('id', $row)) {
                    $id = strtolower($row['id']);
                    if (isset($outcomeIds[$id])) {
                        $errors[$field.'.id'] = 'Each outcome needs its own reference.';
                    }
                    $outcomeIds[$id] = true;
                    $groups[$key][$index]['id'] = $id;
                }
                // Preserve earlier table wording without requiring a second input.
                if (array_key_exists('description', $row)) {
                    $groups[$key][$index]['description'] = $description;
                }
                if (array_key_exists('statement', $row)) {
                    $groups[$key][$index]['statement'] = $statement;
                }
                if (array_key_exists('peo_ids', $row)) {
                    // Checkbox order has no meaning; use PEO order for stable comparisons.
                    $groups[$key][$index]['peo_ids'] = array_values(array_intersect($objectiveIds, $links));
                }
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $groups;
    }

    /** The check before submitting or approving: complete components only while config requires them. */
    public function validateForSubmission(mixed $outcomes, array $objectives): array
    {
        return $this->validate($outcomes, (bool) config('curriculum.require_program_components'), $objectives);
    }

    /** Readable field names for outcome validation messages. */
    public function attributes(): array
    {
        return [
            'programOutcomes' => 'outcome sections', 'programOutcomes.*' => 'section outcomes',
            'programOutcomes.*.*' => 'outcome', 'programOutcomes.*.*.code' => 'outcome code',
            'programOutcomes.*.*.statement' => 'outcome statement',
            'programOutcomes.*.*.id' => 'outcome reference',
            'programOutcomes.*.*.description' => 'table description',
            'programOutcomes.*.*.peo_ids' => 'PEO relationships',
            'programOutcomes.*.*.peo_ids.*' => 'PEO reference',
            'programObjectives.sections' => 'outcome sections',
            'programObjectives.number' => 'PEO section number',
            'programObjectives.outcome_number' => 'Program Outcomes section number',
            'programObjectives.title' => 'PEO section heading',
            'programObjectives.sections.*' => 'outcome section',
            'programObjectives.sections.*.id' => 'outcome section reference',
            'programObjectives.sections.*.number' => 'section number',
            'programObjectives.sections.*.title' => 'section heading',
            'programObjectives.items' => 'PEOs', 'programObjectives.items.*.id' => 'PEO reference',
            'programObjectives.items.*.description' => 'PEO description',
        ];
    }

    /** Section headings for older records that stored outcomes in the three fixed groups. */
    public function legacySections(array $outcomes, string $programName = 'the selected program'): array
    {
        $sections = [];
        foreach (self::LEGACY_GROUPS as $key => $label) {
            if (array_key_exists($key, $outcomes)) {
                $sections[] = ['id' => $key, 'number' => '',
                    'title' => $key === 'program_specific' ? $label.' '.$programName : $label];
            }
        }

        return $sections;
    }

    /** The outcomes grouped under their section headings, for display. */
    public function forDisplay(array $outcomes, string $programName, ?array $sections = null): array
    {
        $groups = [];
        foreach ($sections ?? $this->legacySections($outcomes, $programName) as $section) {
            $key = $section['id'];
            $title = $section['title'] !== '' ? $section['title'] : 'Untitled outcome section';
            $groups[] = [
                'key' => $key,
                'label' => trim($section['number'].' '.$title),
                'rows' => array_map(static fn ($row) => [
                    // Table-only legacy records retain their recorded wording.
                    'code' => $row['code'], 'description' => $row['statement'] ?? $row['description'] ?? '',
                    'statement' => $row['statement'] ?? '', 'peo_ids' => $row['peo_ids'] ?? [],
                ], $outcomes[$key] ?? []),
            ];
        }

        return $groups;
    }

    /** The Program Educational Objectives prepared for display. */
    public function objectivesForDisplay(array $objectives): array
    {
        $title = $objectives['title'] ?? 'Program Educational Objectives';
        $items = [];
        foreach ($objectives['items'] ?? [] as $index => $item) {
            $items[] = [...$item, 'label' => 'PEO '.($index + 1)];
        }

        return [
            'heading' => trim(($objectives['number'] ?? '').' '.($title !== '' ? $title : 'Untitled PEO section')),
            'introduction' => $objectives['introduction'] ?? '',
            'outcome_introduction' => $objectives['outcome_introduction'] ?? '',
            'outcome_heading' => trim(($objectives['outcome_number'] ?? '').' Program Outcomes'),
            'items' => $items,
            // Wide matrices continue in labelled column groups in the A4 export.
            'column_groups' => array_chunk($items, 6),
        ];
    }
}
