<?php

namespace Tests\Unit;

use App\Services\Curriculum\Export\OadChecklistRows;
use PHPUnit\Framework\TestCase;

class OadChecklistRowsTest extends TestCase
{
    private function row(string $code, $units, int $year = 1, int $semester = 1, array $changes = []): array
    {
        return [
            'code' => $code, 'title' => $code.' title', 'units' => $units, 'prerequisites' => 'NONE',
            'year_level' => $year, 'semester' => $semester, 'entry_type' => 'Checklist course',
            'elective_group' => null, ...$changes,
        ];
    }

    /** First Year, First Semester of the BSIT 2024 OAD Checklist: printed total 20. */
    private function firstSemester(int $semester = 1, string $nstp = 'NSTP 1100'): array
    {
        $rows = [];
        foreach (['COMSCI 1100', 'COMSCI 1101', 'INTECH 1100', 'MATH 1100', 'PSYCH 1100', 'SOCSCI 1110'] as $code) {
            $rows[] = $this->row($code, 3, 1, $semester);
        }
        $rows[] = $this->row('PATHFIT '.$semester, 2, 1, $semester);
        $rows[] = $this->row($nstp, 3, 1, $semester);

        return $rows;
    }

    public function test_nstp_units_are_bracketed_and_left_out_of_totals(): void
    {
        $semester = (new OadChecklistRows())->build($this->firstSemester())['years'][0]['semesters'][0];
        $this->assertSame(20, $semester['total']);
        $nstp = collect($semester['rows'])->firstWhere('code', 'NSTP 1100');
        $this->assertSame('[3]', $nstp['units']);
        $this->assertTrue($nstp['non_credit']);
        $this->assertSame('3', collect($semester['rows'])->firstWhere('code', 'MATH 1100')['units']);
    }

    public function test_nstp_code_variants_are_non_credit(): void
    {
        foreach (['nstp 1100', '  NSTP1200', 'NSTP'] as $code) {
            $this->assertTrue(OadChecklistRows::isNonCredit($code), $code);
        }
        foreach (['INTECH 1100', '', null, 'X NSTP'] as $code) {
            $this->assertFalse(OadChecklistRows::isNonCredit($code), (string) $code);
        }
    }

    public function test_grand_total_skips_nstp_and_elective_options(): void
    {
        $rows = [...$this->firstSemester(1, 'NSTP 1100'), ...$this->firstSemester(2, 'NSTP 1200'),
            $this->row('ITELEC 4111', 3, 0, 0, ['year_level' => null, 'semester' => null,
                'entry_type' => 'Elective option', 'elective_group' => 'MAJOR IN SOFTWARE'])];
        $checklist = (new OadChecklistRows())->build($rows);
        $this->assertSame(40, $checklist['total_units']);
        $this->assertFalse($checklist['has_missing_units']);
        $this->assertSame([20, 20], array_column($checklist['years'][0]['semesters'], 'total'));
        $this->assertSame('MAJOR IN SOFTWARE', $checklist['elective_groups'][0]['label']);
        $this->assertSame('ITELEC 4111', $checklist['elective_groups'][0]['rows'][0]['code']);
    }

    public function test_missing_units_are_flagged_not_invented(): void
    {
        $checklist = (new OadChecklistRows())->build([$this->row('IT 1100', 3), $this->row('IT 1101', null)]);
        $semester = $checklist['years'][0]['semesters'][0];
        $this->assertTrue($semester['has_missing_units']);
        $this->assertTrue($checklist['has_missing_units']);
        $this->assertSame(3, $checklist['total_units']);
        $this->assertSame('', $semester['rows'][1]['units']);
    }

    public function test_year_and_semester_labels_and_order(): void
    {
        $checklist = (new OadChecklistRows())->build([
            $this->row('IT 2300', 3, 2, 3), $this->row('IT 1100', 3, 1, 1), $this->row('IT 2100', 3, 2, 1),
        ]);
        $this->assertSame(['FIRST YEAR', 'SECOND YEAR'], array_column($checklist['years'], 'label'));
        $this->assertSame(['First Semester', 'Mid Year / Summer'], array_column($checklist['years'][1]['semesters'], 'label'));
    }

    public function test_specialization_prefixes_the_elective_group_label(): void
    {
        $checklist = (new OadChecklistRows())->build([
            $this->row('ITELEC 4100', 3, 0, 0, ['year_level' => null, 'semester' => null, 'entry_type' => 'Elective option',
                'elective_group' => 'Professional electives', 'specialization' => 'Software']),
            $this->row('ITELEC 4200', 3, 0, 0, ['year_level' => null, 'semester' => null, 'entry_type' => 'Elective option',
                'elective_group' => null]),
        ]);
        $this->assertSame(['Software: Professional electives', 'Unassigned elective group'], array_column($checklist['elective_groups'], 'label'));
    }

    public function test_string_units_from_saved_records_are_summed(): void
    {
        $checklist = (new OadChecklistRows())->build([$this->row('IT 1100', '3'), $this->row('IT 1101', '1.5')]);
        $this->assertEquals(4.5, $checklist['total_units']);
        $this->assertSame('1.5', $checklist['years'][0]['semesters'][0]['rows'][1]['units']);
    }
}
