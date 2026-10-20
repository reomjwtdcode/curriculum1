<?php

namespace Database\Seeders;

use App\Services\Curriculum\Reference\LocalReferenceSeeder;
use Illuminate\Database\Seeder;

class LocalCaisReferenceSeeder extends Seeder
{
    public function run(LocalReferenceSeeder $references): void
    {
        $result = $references->run();
        $this->command?->info(count($result['colleges']).' colleges and '.count($result['programs']).' entry mappings prepared. IDs are local only.');
    }
}
