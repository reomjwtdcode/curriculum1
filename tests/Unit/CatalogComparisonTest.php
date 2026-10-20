<?php

namespace Tests\Unit;

use App\Services\Curriculum\Catalog\CatalogComparison;
use PHPUnit\Framework\TestCase;

class CatalogComparisonTest extends TestCase
{
    private function subject(array $changes = []): array
    {
        return [...['id' => '1', 'identity' => null, 'code' => 'IT 101', 'title' => 'Introduction to Computing', 'units' => 3, 'year_level' => 1, 'semester' => 1, 'prerequisites' => null, 'prerequisite_units' => null, 'class_type' => 'Lecture', 'lab_type' => null], ...$changes];
    }

    public function test_case_and_whitespace_changes_remain_visible_while_numeric_types_match(): void
    {
        $result = (new CatalogComparison())->compare([$this->subject()], [$this->subject(['id' => '2', 'code' => 'it 101', 'title' => 'Introduction to Computing ', 'units' => '3'])]);
        $this->assertSame(['code', 'title'], array_keys($result['rows'][0]['differences']));
        $this->assertSame(1, $result['counts']['changed']);
    }

    public function test_duplicate_codes_are_ambiguous_and_not_silently_paired(): void
    {
        $result = (new CatalogComparison())->compare([$this->subject(), $this->subject(['id' => '2', 'title' => 'Other subject'])], [$this->subject(['id' => '3'])]);
        $this->assertSame(1, $result['counts']['ambiguous']);
        $this->assertCount(2, $result['rows'][0]['left']);
    }

    public function test_changed_codes_require_a_stable_identity_to_be_paired(): void
    {
        $comparator = new CatalogComparison();
        $withoutIdentity = $comparator->compare([$this->subject()], [$this->subject(['id' => '2', 'code' => 'IT 100'])]);
        $this->assertSame(1, $withoutIdentity['counts']['added']);
        $this->assertSame(1, $withoutIdentity['counts']['removed']);
        $withIdentity = $comparator->compare([$this->subject(['identity' => 'computing'])], [$this->subject(['identity' => 'computing', 'code' => 'IT 100'])]);
        $this->assertSame(1, $withIdentity['counts']['changed']);
    }
}
