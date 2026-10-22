<?php

namespace App\Services\Curriculum\Reference;

use App\Models\CurriculumProgramRequest;
use App\Services\Curriculum\Access\CurriculumAccess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProgramManifest
{
    private ?array $inventory = null;

    public function data(): array
    {
        $manifest = json_decode(File::get(database_path('imports/clsu-programs.json')), true, 512, JSON_THROW_ON_ERROR);
        Validator::make($manifest, [
            'colleges' => ['required', 'array'],
            'colleges.*.key' => ['required', 'string', 'distinct'],
            'colleges.*.name' => ['required', 'string'],
            'colleges.*.departments' => ['present', 'array'],
            'colleges.*.departments.*.key' => ['required', 'string'],
            'colleges.*.departments.*.name' => ['required', 'string'],
            'colleges.*.programs' => ['present', 'array'],
            'colleges.*.programs.*.key' => ['required', 'string', 'distinct'],
            'colleges.*.programs.*.name' => ['required', 'string'],
            'colleges.*.programs.*.base_program_name' => ['required_with:colleges.*.programs.*.specialization_name', 'string'],
            'colleges.*.programs.*.specialization_name' => ['required_with:colleges.*.programs.*.base_program_name', 'string'],
        ])->validate();

        return $manifest;
    }

    private function inventoryReference(): array
    {
        if ($this->inventory !== null) {
            return $this->inventory;
        }
        $colleges = $departments = $programs = [];

        foreach ($this->data()['colleges'] as $college) {
            $colleges[] = ['id' => $college['key'], 'name' => $college['name']];
            foreach ($college['departments'] as $department) {
                $departments[] = ['id' => $college['key'].':'.$department['key'], 'college_id' => $college['key'], 'name' => $department['name']];
            }
            foreach ($college['programs'] as $program) {
                $programs[] = [
                    'id' => $program['key'], 'college_id' => $college['key'], 'name' => $program['name'],
                    'base_program_id' => isset($program['base_program_name']) ? Str::slug($program['base_program_name']) : $program['key'],
                    'base_program_name' => $program['base_program_name'] ?? $program['name'],
                    'major_name' => $program['specialization_name'] ?? null,
                    'checklist_structure' => $program['key'] === 'bachelor-of-science-in-information-technology' ? 'shared' : 'separate',
                    'specialization_names' => [],
                ];
            }
        }

        return $this->inventory = compact('colleges', 'departments', 'programs');
    }

    public function inventoryPrograms(): array
    {
        return $this->inventoryReference()['programs'];
    }

    public function reference(): array
    {
        $reference = $this->inventoryReference();
        $ids = array_column($reference['programs'], 'id');
        foreach ($this->inventoryPrograms() as $entry) {
            if (! in_array($entry['base_program_id'], $ids, true)) {
                $reference['programs'][] = [...$entry, 'id' => $entry['base_program_id'],
                    'name' => $entry['base_program_name'], 'major_name' => null];
                $ids[] = $entry['base_program_id'];
            }
        }
        $model = new CurriculumProgramRequest();
        if ($model->getConnection()->getSchemaBuilder()->hasTable($model->getTable())) {
            foreach ($model->newQuery()->with('majors')->approved()->orderBy('name')->get() as $program) {
                array_push($reference['programs'], ...$program->referenceEntries());
            }
        }

        return $reference;
    }

    public function entryOptions(mixed $program = ''): array
    {
        $programOptions = $majorOptions = [];
        foreach ($this->reference()['programs'] as $entry) {
            if (request()->route() && auth()->user()?->hasPermissionTo('curricula.create')
                && ! app(CurriculumAccess::class)->assigned(auth()->user(), $entry['id'])) {
                continue;
            }
            $programOptions[$entry['base_program_id']] = [
                'id' => $entry['base_program_id'], 'name' => $entry['base_program_name'],
            ];
            if (is_string($program) && $entry['base_program_id'] === $program && $entry['major_name'] !== null) {
                // The value remains the original inventory entry, not a CAIS major ID.
                $majorOptions[] = ['id' => $entry['id'], 'name' => $entry['major_name']];
            }
        }

        $selected = collect($this->reference()['programs'])->firstWhere('id', $program);

        return ['programOptions' => array_values($programOptions), 'majorOptions' => $majorOptions,
            'checklistStructure' => $selected['checklist_structure'] ?? 'separate',
            'specializationNames' => $selected['specialization_names'] ?? []];
    }

    public function selectionRules(mixed $program): array
    {
        $options = $this->entryOptions($program);

        return [
            'program' => ['required', 'string', Rule::in(array_column($options['programOptions'], 'id'))],
            'major' => ['nullable', 'string',
                Rule::in(array_column($options['majorOptions'], 'id'))],
        ];
    }

    public function resolveSelection(mixed $program, mixed $major): array
    {
        Validator::make(compact('program', 'major'), $this->selectionRules($program))->validate();

        return collect($this->reference()['programs'])->firstWhere('id', filled($major) ? $major : $program);
    }
}
