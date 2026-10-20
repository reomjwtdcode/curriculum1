<?php

namespace Tests\Unit;

use App\Services\Curriculum\Import\ProgramOfStudyExtractor;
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
}
