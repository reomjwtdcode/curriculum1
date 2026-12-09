<?php

namespace Tests\Feature;

use App\Services\Curriculum\Reference\ProgramManifest;
use Tests\TestCase;

/**
 * The CAIS IDs in config/curriculum_publication.php (MD/27, Dec 9, 2026). Every installation needs them to save,
 * import and approve: without a mapping, Publisher::plan() refuses the program. Reads the file itself, because
 * TestCase replaces the mappings with its own for the other tests.
 */
class ProgramMappingConfigTest extends TestCase
{
    private function shipped(): array
    {
        return require config_path('curriculum_publication.php');
    }

    public function test_every_inventory_program_has_a_cais_mapping(): void
    {
        $programs = $this->shipped()['programs'];
        $pairs = [];
        foreach (app(ProgramManifest::class)->reference()['programs'] as $entry) {
            $this->assertArrayHasKey($entry['id'], $programs, $entry['id']);
            $mapping = $programs[$entry['id']];
            $this->assertIsInt($mapping['course_id'], $entry['id']);
            $this->assertGreaterThan(0, $mapping['course_id'], $entry['id']);
            // Publisher::plan(): an entry has a major ID exactly when it is a major.
            $this->assertSame($entry['major_name'] === null, $mapping['major_id'] === null, $entry['id']);
            $pairs[] = $mapping['course_id'].'/'.($mapping['major_id'] ?? '-');
        }
        $this->assertSame(count($pairs), count(array_unique($pairs)), 'Two programs share one CAIS program and major.');
    }

    public function test_every_inventory_college_has_a_cais_mapping(): void
    {
        $colleges = $this->shipped()['colleges'];
        foreach (app(ProgramManifest::class)->reference()['colleges'] as $college) {
            $this->assertArrayHasKey($college['id'], $colleges, $college['id']);
            $this->assertIsInt($colleges[$college['id']], $college['id']);
        }
    }

    public function test_the_config_maps_nothing_outside_the_inventory(): void
    {
        $reference = app(ProgramManifest::class)->reference();
        $this->assertSame([], array_diff(array_keys($this->shipped()['programs']), array_column($reference['programs'], 'id')));
        $this->assertSame([], array_diff(array_keys($this->shipped()['colleges']), array_column($reference['colleges'], 'id')));
    }
}
