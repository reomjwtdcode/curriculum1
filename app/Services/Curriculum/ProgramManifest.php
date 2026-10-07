<?php

namespace App\Services\Curriculum;

class ProgramManifest
{
    public function data(): array
    {
        return json_decode(file_get_contents(database_path('imports/clsu-programs.json')), true, 512, JSON_THROW_ON_ERROR);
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
