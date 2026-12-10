<?php

namespace Tests\Unit;

use App\Services\Curriculum\Catalog\CatalogExplorer;
use PHPUnit\Framework\TestCase;

class CatalogPrefixTest extends TestCase
{
    public function test_a_roman_numeral_code_files_under_its_prefix_and_other_codes_keep_theirs(): void
    {
        $expected = [
            'NSTP I' => 'NSTP', 'NSTP II' => 'NSTP', 'Nstp XXXVIII' => 'Nstp',
            // Unchanged:
            'NSTP 1100' => 'NSTP', 'COMSCI 1100' => 'COMSCI', 'BAFIL 4400 A' => 'BAFIL', 'GE Elec 3' => 'GE Elec',
            'ITELEC 4____' => 'ITELEC', '_______' => '_______', 'AGRIC 4400A/4401A' => 'AGRIC',
            'Math Elective' => 'Math Elective', 'NSTPI' => 'NSTPI', 'NSTP IIII' => 'NSTP IIII',
        ];
        foreach ($expected as $code => $prefix) {
            $this->assertSame($prefix, CatalogExplorer::prefix($code), $code);
        }
    }
}
