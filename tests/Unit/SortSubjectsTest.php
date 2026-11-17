<?php

namespace Tests\Unit;

use App\Services\Curriculum\Catalog\CatalogExplorer;
use App\Services\Curriculum\Catalog\ListService;
use App\Services\Curriculum\Validation\ChecklistReview;
use PHPUnit\Framework\TestCase;

/** sortSubjects() builds each sort key once; the order must be exactly what the old per-comparison sort gave. */
class SortSubjectsTest extends TestCase
{
    public function test_sort_subjects_matches_the_old_order(): void
    {
        $departments = ['Department of IT', 'Department of Biology', 'Unassigned department'];
        $codes = ['IT 101', 'IT 20', '1100', '20', 'BIO 1', 'it 101', 'IT 101'];
        $subjects = [];
        mt_srand(42);
        for ($i = 0; $i < 400; $i++) {
            $subjects[] = [
                'id' => 'row-'.$i,
                'department_name' => $departments[mt_rand(0, 2)],
                'code' => $codes[mt_rand(0, 6)],
                'effective_year' => [null, '2024', '2024-2025', '2020', ''][mt_rand(0, 4)],
                'version' => [null, 1, 2, 3][mt_rand(0, 3)],
                'program_name' => ['BS Information Technology', 'BS Biology'][mt_rand(0, 1)],
            ];
        }
        $old = $subjects;
        usort($old, fn ($a, $b) => [$a['department_name'], $a['code'], -((int) $a['effective_year']), -($a['version'] ?? 0), $a['program_name']]
            <=> [$b['department_name'], $b['code'], -((int) $b['effective_year']), -($b['version'] ?? 0), $b['program_name']]);

        $explorer = new CatalogExplorer(new ListService(), $this->createStub(ChecklistReview::class));

        $this->assertSame(array_column($old, 'id'), array_column($explorer->sortSubjects($subjects), 'id'));
    }
}
