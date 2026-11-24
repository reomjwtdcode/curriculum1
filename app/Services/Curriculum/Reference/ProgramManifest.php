<?php

namespace App\Services\Curriculum\Reference;

use App\Models\Curriculum\RequestedProgram;
use App\Services\Curriculum\Access\AccessScope;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProgramManifest
{
    private ?array $inventory = null;

    /** The checked contents of database/imports/clsu-programs.json. */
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
            'colleges.*.departments.*.display_name' => ['sometimes', 'required', 'string'],
            'colleges.*.programs' => ['present', 'array'],
            'colleges.*.programs.*.key' => ['required', 'string', 'distinct'],
            'colleges.*.programs.*.name' => ['required', 'string'],
            'colleges.*.programs.*.display_name' => ['sometimes', 'required', 'string'],
            'colleges.*.programs.*.base_program_display_name' => ['sometimes', 'required', 'string'],
            'colleges.*.programs.*.base_program_name' => ['required_with:colleges.*.programs.*.specialization_name', 'string'],
            'colleges.*.programs.*.specialization_name' => ['required_with:colleges.*.programs.*.base_program_name', 'string'],
            'colleges.*.program_departments' => ['required', 'array'],
            'colleges.*.program_departments.*.program_key' => ['required', 'string'],
            'colleges.*.program_departments.*.department_key' => ['required', 'string'],
            'colleges.*.program_departments.*.role' => ['required', Rule::in(['primary', 'supporting'])],
        ])->validate();
        foreach ($manifest['colleges'] as $college) {
            $this->validateRelationships($college);
        }

        return $manifest;
    }

    private function validateRelationships(array $college): void
    {
        $departmentKeys = array_column($college['departments'], 'key');
        $programKeys = array_unique(array_map(fn ($program) => $this->baseKey($program), $college['programs']));
        $pairs = $primary = [];
        foreach ($college['program_departments'] as $link) {
            $pair = $link['program_key'].'|'.$link['department_key'];
            if (! in_array($link['program_key'], $programKeys, true)
                || ! in_array($link['department_key'], $departmentKeys, true) || isset($pairs[$pair])) {
                throw ValidationException::withMessages([
                    'program_departments' => 'Relationships must use unique program/department pairs within their college.',
                ]);
            }
            $pairs[$pair] = true;
            if ($link['role'] === 'primary') {
                $primary[$link['program_key']] = ($primary[$link['program_key']] ?? 0) + 1;
            }
        }
        foreach ($programKeys as $key) {
            if (($primary[$key] ?? 0) !== 1) {
                throw ValidationException::withMessages(['program_departments' => 'Each inventory program must have exactly one primary department.']);
            }
        }
        if (count($departmentKeys) !== count(array_unique($departmentKeys))) {
            throw ValidationException::withMessages(['departments' => 'Department keys must be unique within a college.']);
        }
    }

    private function baseKey(array $program): string
    {
        // Display-name corrections must never change saved program or major identities.
        return isset($program['base_program_name']) ? Str::slug($program['base_program_name']) : $program['key'];
    }

    private function inventoryReference(): array
    {
        if ($this->inventory !== null) {
            return $this->inventory;
        }
        $colleges = $departments = $programs = [];

        foreach ($this->data()['colleges'] as $college) {
            $colleges[] = ['id' => $college['key'], 'name' => $college['name']];
            $collegeDepartments = [];
            foreach ($college['departments'] as $department) {
                $collegeDepartments[$department['key']] = [
                    'id' => $college['key'].':'.$department['key'], 'college_id' => $college['key'],
                    'name' => $department['display_name'] ?? $department['name'],
                ];
            }
            array_push($departments, ...array_values($collegeDepartments));
            $relationships = [];
            foreach ($college['program_departments'] as $link) {
                $relationships[$link['program_key']][] = [...$collegeDepartments[$link['department_key']], 'role' => $link['role']];
            }
            foreach ($college['programs'] as $program) {
                $programs[] = [
                    'id' => $program['key'], 'college_id' => $college['key'], 'name' => $program['display_name'] ?? $program['name'],
                    'base_program_id' => $this->baseKey($program),
                    'base_program_name' => $program['base_program_display_name'] ?? $program['base_program_name']
                        ?? $program['display_name'] ?? $program['name'],
                    'source_base_program_name' => $program['base_program_name'] ?? $program['name'],
                    'departments' => $relationships[$this->baseKey($program)],
                    'major_name' => $program['specialization_name'] ?? null,
                    'checklist_structure' => $program['key'] === 'bachelor-of-science-in-information-technology' ? 'shared' : 'separate',
                    'specialization_names' => [],
                ];
            }
        }

        return $this->inventory = compact('colleges', 'departments', 'programs');
    }

    /**
     * A department ("<college>:<department>") with its college's name, or null when the program list no longer has it.
     * Reads the program list file only (no database), so the workspace top bar can use it on every page.
     */
    public function department(string $id): ?array
    {
        $reference = $this->inventoryReference();
        $department = collect($reference['departments'])->firstWhere('id', $id);
        if ($department === null) {
            return null;
        }

        return [
            'name' => $department['name'],
            'college_name' => collect($reference['colleges'])->firstWhere('id', $department['college_id'])['name'],
        ];
    }

    /** Every program and major from the manifest and approved program requests. */
    public function inventoryPrograms(): array
    {
        return $this->inventoryReference()['programs'];
    }

    /** Colleges, departments and programs (with their base programs) as the rest of the module uses them. */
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
        array_push($reference['programs'], ...$this->requestedProgramEntries());

        return $reference;
    }

    /**
     * Program-list entries of approved program requests, ordered by name. Each entry's `departments` holds its owning
     * department (role `primary`), or nothing when none is set or the department is not in the inventory.
     */
    public function requestedProgramEntries(): array
    {
        $model = new RequestedProgram();
        if (! $model->getConnection()->getSchemaBuilder()->hasTable($model->getTable())) {
            return [];
        }
        $departments = collect($this->inventoryReference()['departments'])->keyBy('id');
        $entries = [];
        foreach ($model->newQuery()->with('majors')->approved()->orderBy('name')->get() as $program) {
            $department = $departments->get($program->department_key ?? '');
            array_push($entries, ...$program->referenceEntries($department ? [[...$department, 'role' => 'primary']] : []));
        }

        return $entries;
    }

    /** Program/major choices for the entry dropdowns: a chair sees only their assigned programs. */
    public function entryOptions(mixed $program = ''): array
    {
        return $this->programChoices($program, onlyAssigned: true);
    }

    private function programChoices(mixed $program, bool $onlyAssigned): array
    {
        $programOptions = $majorOptions = [];
        $assigned = null;
        foreach ($this->reference()['programs'] as $entry) {
            // AccessScope is looked up here (not injected): AccessScope also uses ProgramManifest.
            // Its programKeys() answers for the whole list at once instead of once per program.
            if ($onlyAssigned && request()->route() && auth()->user()?->can('curricula.create')) {
                $assigned ??= app(AccessScope::class)->programKeys(auth()->user());
                if (! in_array($entry['id'], $assigned, true)) {
                    continue;
                }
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

    /**
     * Input validation only: the program and major must exist in the inventory. Whether this user may
     * create curricula for it is decided once, in the service, by AccessScope::canCreate() (cleanup Step 8).
     */
    public function selectionRules(mixed $program): array
    {
        $options = $this->programChoices($program, onlyAssigned: false);

        return [
            'program' => ['required', 'string', Rule::in(array_column($options['programOptions'], 'id'))],
            'major' => ['nullable', 'string',
                Rule::in(array_column($options['majorOptions'], 'id'))],
        ];
    }

    /** The program entry for a chosen program and major (validated). */
    public function resolveSelection(mixed $program, mixed $major): array
    {
        Validator::make(compact('program', 'major'), $this->selectionRules($program))->validate();

        return collect($this->reference()['programs'])->firstWhere('id', filled($major) ? $major : $program);
    }
}
