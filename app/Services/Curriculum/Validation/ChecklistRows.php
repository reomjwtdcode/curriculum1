<?php

namespace App\Services\Curriculum\Validation;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Checks Program of Study subject rows for imports, manual entry, revisions, and publication. */
class ChecklistRows
{
    public const FIELDS = [
        'code', 'title', 'lecture_units', 'laboratory_units', 'units', 'prerequisites',
        'year_level', 'semester', 'entry_type', 'elective_group', 'specialization', 'source_page',
    ];

    private const PREREQUISITE_FIELDS = ['row_key', 'prerequisite_subjects', 'prerequisite_text'];

    public function __construct(private readonly ChecklistPrerequisites $prerequisites)
    {
    }

    /** Rows ready to save as a reviewed curriculum. */
    public function validate(mixed $rows, ?array $pages = null, bool $revision = false): array
    {
        $rules = [
            'rows' => ['required', 'array', 'min:1', 'max:500'],
            'rows.*' => ['required', 'array:'.implode(',', [...self::FIELDS, ...self::PREREQUISITE_FIELDS])],
            'rows.*.code' => ['required', 'string', 'max:100'],
            'rows.*.title' => ['required', 'string', 'max:1000'],
            'rows.*.units' => ['required', 'numeric', 'min:0', 'max:100'],
            'rows.*.lecture_units' => ['present', 'nullable', function ($attribute, $value, $fail) {
                if ((! is_string($value) && ! is_int($value)) || strlen((string) $value) > 40) {
                    $fail('Enter units as a whole number from 0 to 12.');
                }
            }],
            'rows.*.laboratory_units' => ['present', 'nullable', function ($attribute, $value, $fail) {
                if ((! is_string($value) && ! is_int($value)) || strlen((string) $value) > 40) {
                    $fail('Enter units as a whole number from 0 to 12.');
                }
            }],
            'rows.*.prerequisites' => ['present', 'nullable', 'string', 'max:2000'],
            'rows.*.row_key' => ['sometimes', 'required', 'uuid', 'distinct:strict'],
            'rows.*.prerequisite_subjects' => ['sometimes', 'array', 'max:500'],
            'rows.*.prerequisite_subjects.*' => ['required', 'string', 'uuid'],
            'rows.*.prerequisite_text' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'rows.*.year_level' => ['present', 'nullable', 'integer', 'between:1,6'],
            'rows.*.semester' => ['present', 'nullable', 'integer', 'between:1,3'],
            'rows.*.entry_type' => ['required', Rule::in(['Checklist course', 'Elective slot', 'Elective option'])],
            'rows.*.specialization' => ['nullable', 'string', 'max:100'],
            'rows.*.elective_group' => ['present', 'nullable', 'string', 'max:255'],
            'rows.*.source_page' => $pages === null
                ? ['present', 'nullable', 'integer', 'prohibited']
                : [$revision ? 'nullable' : 'required', 'integer', Rule::in($pages)],
        ];
        $validated = Validator::make(['rows' => $rows], $rules)->validate()['rows'];
        $errors = [];
        foreach ($validated as $index => $row) {
            if (filled($row['specialization'] ?? null) && $row['entry_type'] !== 'Elective option') {
                $errors['rows.'.$index.'.specialization'] = 'Assign a specialization to an elective choice. '
                    .'Common checklist courses and elective slots are counted once.';
            }
            if ($row['entry_type'] === 'Elective option') {
                if (blank($row['elective_group'])) {
                    $errors['rows.'.$index.'.elective_group'] = 'Enter the elective option group from the Program of Study.';
                }
            } else {
                foreach (['year_level', 'semester'] as $field) {
                    if (blank($row[$field])) {
                        $errors['rows.'.$index.'.'.$field] = 'Enter the checklist year and semester.';
                    }
                }
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        if (! collect($validated)->contains(fn ($row) => $row['entry_type'] !== 'Elective option')) {
            throw ValidationException::withMessages(['rows' => 'Include the Program of Study checklist, not only elective options.']);
        }

        return $this->prerequisites->resolve(array_values($validated));
    }

    /** Rows of a draft saved as unfinished: shapes and types only, blanks allowed. */
    public function validateUnfinished(array $rows): array
    {
        return Validator::make(['rows' => $rows], [
            'rows' => ['present', 'array', 'max:500'],
            'rows.*' => ['array:'.implode(',', [...self::FIELDS, ...self::PREREQUISITE_FIELDS])],
            'rows.*.code' => ['nullable', 'string', 'max:100'],
            'rows.*.title' => ['nullable', 'string', 'max:1000'],
            'rows.*.lecture_units' => ['present'], 'rows.*.laboratory_units' => ['present'], 'rows.*.units' => ['present'],
            'rows.*.prerequisites' => ['nullable', 'string', 'max:2000'],
            'rows.*.prerequisite_text' => ['nullable', 'string', 'max:2000'],
            'rows.*.row_key' => ['nullable', 'uuid'],
            'rows.*.prerequisite_subjects' => ['nullable', 'array', 'max:500'],
            'rows.*.prerequisite_subjects.*' => ['string', 'uuid'],
            'rows.*.year_level' => ['nullable', 'integer', 'between:1,6'],
            'rows.*.semester' => ['nullable', 'integer', 'between:1,3'],
            'rows.*.entry_type' => ['nullable', Rule::in(['Checklist course', 'Elective slot', 'Elective option'])],
            'rows.*.specialization' => ['nullable', 'string', 'max:100'],
            'rows.*.elective_group' => ['nullable', 'string', 'max:180'],
            'rows.*.source_page' => ['nullable', 'integer', 'between:1,150'],
        ])->validate()['rows'];
    }
}
