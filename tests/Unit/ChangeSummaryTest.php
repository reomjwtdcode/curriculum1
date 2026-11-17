<?php

namespace Tests\Unit;

use App\Services\Curriculum\ChangeLog\ChangeSummary;
use PHPUnit\Framework\TestCase;

class ChangeSummaryTest extends TestCase
{
    private function row(string $key, string $code, array $changes = []): array
    {
        return ['row_key' => $key, 'code' => $code, 'title' => 'Title '.$code, 'units' => 3, 'lecture_units' => '3',
            'laboratory_units' => '0', 'year_level' => 1, 'semester' => 1, 'prerequisites' => '-', ...$changes];
    }

    public function test_added_removed_and_changed_subjects_are_matched_by_row_key(): void
    {
        $before = ['label' => 'BSIT 2024', 'subjects' => [
            $this->row('a', 'IT 1100'), $this->row('b', 'IT 1200'), $this->row('c', 'IT 1300'),
        ]];
        $after = ['label' => 'BSIT 2024', 'subjects' => [
            // Same row key with a new code: a change, not a removal plus an addition.
            $this->row('a', 'IT 1101', ['title' => 'Title IT 1100', 'units' => '4', 'lecture_units' => '4', 'semester' => 2]),
            $this->row('c', 'IT 1300'),
            $this->row('d', 'IT 1400'),
        ]];

        $this->assertSame([
            'added' => ['IT 1400 Title IT 1400'],
            'removed' => ['IT 1200 Title IT 1200'],
            'changed' => [['subject' => 'IT 1101 Title IT 1100', 'fields' => ['Catalog code', 'Units', 'Lecture units', 'Semester']]],
        ], (new ChangeSummary())->between($before, $after));
    }

    public function test_equal_values_in_other_forms_are_not_changes(): void
    {
        $before = ['subjects' => [$this->row('a', 'IT 1100', ['units' => 3, 'prerequisites' => null])],
            'program_outcomes' => ['all_programs' => [['code' => 'a', 'description' => 'Communicate.']]]];
        // "3.0" equals 3, "" equals null, and a JSON round trip may reorder keys.
        $after = ['subjects' => [$this->row('a', 'IT 1100', ['units' => '3.0', 'prerequisites' => ''])],
            'program_outcomes' => ['all_programs' => [['description' => 'Communicate.', 'code' => 'a']]]];

        $this->assertSame([], (new ChangeSummary())->between($before, $after));
    }

    public function test_other_parts_of_the_curriculum_are_listed_by_name(): void
    {
        $before = ['label' => 'Old', 'effective_year' => '2024', 'curriculum_map' => [], 'subjects' => []];
        $after = ['label' => 'New', 'effective_year' => '2025', 'curriculum_map' => ['legend' => ['I']], 'subjects' => []];

        $this->assertSame(
            ['sections' => ['Title', 'Effective year', 'Curriculum map']],
            (new ChangeSummary())->between($before, $after),
        );
    }

    public function test_rows_without_a_row_key_fall_back_to_their_code(): void
    {
        $old = $this->row('x', 'IT 1100');
        $new = $this->row('x', 'IT 1100', ['title' => 'Renamed']);
        unset($old['row_key'], $new['row_key']);

        $this->assertSame(
            ['changed' => [['subject' => 'IT 1100 Renamed', 'fields' => ['Descriptive title']]]],
            (new ChangeSummary())->between(['subjects' => [$old]], ['subjects' => [$new]]),
        );
    }
}
