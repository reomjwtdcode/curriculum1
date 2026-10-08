<?php

namespace App\Services\Curriculum;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;

class ProgramManifest
{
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
        ])->validate();

        return $manifest;
    }

    public function reference(): array
    {
        $colleges = $departments = $programs = [];

        foreach ($this->data()['colleges'] as $college) {
            $colleges[] = ['id' => $college['key'], 'name' => $college['name']];
            foreach ($college['departments'] as $department) {
                $departments[] = ['id' => $college['key'].':'.$department['key'], 'college_id' => $college['key'], 'name' => $department['name']];
            }
            foreach ($college['programs'] as $program) {
                $programs[] = ['id' => $program['key'], 'college_id' => $college['key'], 'name' => $program['name']];
            }
        }

        return compact('colleges', 'departments', 'programs');
    }
}
