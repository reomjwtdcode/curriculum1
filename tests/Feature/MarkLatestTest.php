<?php

namespace Tests\Feature;

use App\Services\Curriculum\Catalog\CatalogExplorer;
use Tests\Fixtures\DemoCatalog;
use Tests\TestCase;

/**
 * After a status filter, only the "latest version" flags need recomputing. markLatest() must give exactly what
 * running the whole decorate() again gave.
 */
class MarkLatestTest extends TestCase
{
    public function test_mark_latest_matches_a_second_decorate_for_every_status_filter(): void
    {
        $explorer = app(CatalogExplorer::class);
        $data = app(DemoCatalog::class)->load();
        foreach ($data['curricula'] as $index => &$record) {
            $record['approval_status'] = ['approved', 'approved', 'draft', 'returned', 'submitted', 'approved'][$index % 6];
        }
        unset($record);
        $decorated = $explorer->decorate($data);

        foreach (['approved', 'draft', 'returned', 'submitted'] as $status) {
            $filtered = $decorated;
            $filtered['curricula'] = array_values(array_filter($decorated['curricula'], fn ($c) => $c['approval_status'] === $status));
            $ids = array_column($filtered['curricula'], 'id');
            $filtered['subjects'] = array_values(array_filter($decorated['subjects'], fn ($s) => in_array($s['curriculum_id'], $ids, true)));

            $expected = $explorer->decorate($filtered);
            $actual = $explorer->markLatest($filtered);

            $this->assertNotSame([], $expected['curricula'], $status);
            $this->assertEquals($this->sorted($expected), $this->sorted($actual), $status);
        }
    }

    /** Compares content regardless of key order inside each row. */
    private function sorted(array $data): array
    {
        foreach (['curricula', 'subjects'] as $list) {
            foreach ($data[$list] as &$row) {
                ksort($row);
            }
            unset($row);
        }

        return $data;
    }
}
