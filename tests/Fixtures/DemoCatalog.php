<?php

namespace Tests\Fixtures;

use App\Services\Curriculum\Reference\ProgramManifest;

class DemoCatalog
{
    public function __construct(private ProgramManifest $manifest)
    {
    }

    public function load(): array
    {
        $reference = $this->manifest->reference();
        $curricula = $subjects = [];
        $it = 'bachelor-of-science-in-information-technology';
        $agriculture = 'bachelor-of-science-in-agriculture';

        foreach ([2020, 2024] as $effectiveYear) {
            foreach ([1, 2] as $version) {
                $id = 'demo-it-'.$effectiveYear.'-v'.$version;
                $curricula[] = ['id' => $id, 'program_id' => $it, 'college_id' => 'engineering', 'effective_year' => (string) $effectiveYear, 'version' => $version, 'label' => 'BSIT '.$effectiveYear.' · Version '.$version];
                $items = [
                    ['IT 101', $version === 1 ? 'Introducton to Computing' : 'Introduction to Computing', 3, 1, 1, 'None'],
                    ['IT 102', 'Fundamentals of Programming', 3, 1, 1, 'None'],
                    ['GE 101', 'Mathematics in the Modern World', 3, 1, 2, 'None'],
                    ['IT 201', 'Data Structures and Algorithms', $effectiveYear === 2024 && $version === 2 ? 4 : 3, 2, $version === 1 ? 2 : 1, 'IT 102'],
                    ['IT 202', 'Database Management Systems', 3, 2, 2, $version === 1 ? 'IT 102' : 'IT 201'],
                ];
                if ($effectiveYear === 2020 || $version === 1) {
                    $items[] = ['IT 203', 'Desktop Application Development', 3, 3, 1, 'IT 201'];
                }
                if ($effectiveYear === 2024 && $version === 2) {
                    $items[] = ['IT 204', 'Web Application Development', 3, 3, 1, 'IT 201'];
                }
                foreach ($items as $item) {
                    $subjects[] = $this->subject(end($curricula), $item, str_starts_with($item[0], 'GE') ? 'engineering:engineering-science' : 'engineering:information-technology');
                }
            }
        }

        foreach ([1, 2] as $version) {
            $id = 'demo-agriculture-2024-v'.$version;
            $curricula[] = ['id' => $id, 'program_id' => $agriculture, 'college_id' => 'agriculture', 'effective_year' => '2024', 'version' => $version, 'label' => 'BSA 2024 · Version '.$version];
            foreach ([
                ['AGRI 101', 'Introduction to Agriculture', 3, 1, 1, 'None'],
                ['SOIL 101', $version === 1 ? 'Fundamentals of Soil Sciene' : 'Fundamentals of Soil Science', 3, 1, 2, 'AGRI 101'],
                ['CROP 101', 'Principles of Crop Production', $version === 1 ? 3 : 4, 2, 1, 'AGRI 101'],
                ['GE 101', 'Mathematics in the Modern World', 3, 1, 2, 'None'],
            ] as $item) {
                $department = str_starts_with($item[0], 'SOIL') ? 'agriculture:soil-science' : 'agriculture:crop-science';
                $subjects[] = $this->subject(end($curricula), $item, $department);
            }
        }

        return [...$reference, 'curricula' => $curricula, 'subjects' => $subjects, 'status' => 'demo', 'message' => 'Sample curricula for review. Effective years, versions, subjects, and department assignments shown here are fictional.'];
    }

    private function subject(array $curriculum, array $item, string $department): array
    {
        return [
            'id' => $curriculum['id'].':'.$item[0],
            'curriculum_id' => $curriculum['id'],
            'program_id' => $curriculum['program_id'],
            'college_id' => $curriculum['college_id'],
            'department_id' => $department,
            'effective_year' => $curriculum['effective_year'],
            'version' => $curriculum['version'],
            'identity' => null,
            'code' => $item[0], 'title' => $item[1], 'units' => $item[2],
            'year_level' => $item[3], 'semester' => $item[4], 'prerequisites' => $item[5],
            'prerequisite_units' => null, 'class_type' => 'Lecture', 'lab_type' => null,
        ];
    }
}
