<?php

namespace Tests\Unit;

use App\Services\Curriculum\Import\ProgramOfStudyExtractor;
use App\Services\Curriculum\Validation\ChecklistReview;
use PHPUnit\Framework\TestCase;

class ChecklistTotalLineTest extends TestCase
{
    public function test_total_labels_do_not_require_a_readable_units_cell(): void
    {
        $method = new \ReflectionMethod(ProgramOfStudyExtractor::class, 'isTotalLine');
        $extractor = new ProgramOfStudyExtractor();
        foreach (['Total', 'TOTAL:', 'Sub Total', 'Total Units', 'Grand Total'] as $label) {
            $line = ['text' => $label, 'cells' => ['code' => '', 'title' => $label, 'units' => '']];
            $this->assertTrue($method->invoke($extractor, $line));
            $line['cells']['units'] = '<>';
            $this->assertTrue($method->invoke($extractor, $line));
        }
        $this->assertFalse((bool) $method->invoke($extractor, [
            'text' => 'MGT 101 Total Quality Management',
            'cells' => ['code' => 'MGT 101', 'title' => 'Total Quality Management', 'units' => ''],
        ]));
    }

    public function test_review_identifies_course_placement_and_source_without_changing_values(): void
    {
        $rows = [[
            'id' => 'saved:0', 'code' => 'ITELEC 4113', 'title' => 'Option',
            'lecture_units' => '3', 'laboratory_units' => '1', 'units' => 3,
            'entry_type' => 'Elective option', 'elective_group' => 'Software',
            'source_page' => 6, 'year_level' => null, 'semester' => null,
            'prerequisites' => 'ComSci 1210; Senior standing',
        ], [
            'id' => 'saved:1', 'code' => 'COMM 1100', 'title' => '',
            'lecture_units' => '', 'laboratory_units' => '-', 'units' => 3,
            'entry_type' => 'Checklist course', 'year_level' => 1, 'semester' => 2,
            'source_page' => 1, 'prerequisites' => 'NSTP 1',
        ]];
        $before = $rows;
        $notes = (new ChecklistReview())->notes($rows);
        $this->assertSame($before, $rows);
        $this->assertCount(5, $notes);
        $this->assertSame(6, $notes[0]['page']);
        $this->assertSame('course-'.hash('sha256', 'saved:0'), $notes[0]['anchor']);
        $this->assertStringContainsString('ITELEC 4113 — Elective options / Software', $notes[0]['message']);
        $this->assertStringContainsString('COMSCI1210', $notes[1]['message']);
        $this->assertStringContainsString('Year 1 / Semester 2', $notes[2]['message']);
        $rows[0]['units'] = 4;
        $rows[0]['prerequisites'] = 'comm1100; Senior standing';
        $this->assertCount(3, (new ChecklistReview())->notes($rows));
    }
}
