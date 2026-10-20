<?php

namespace App\Services\Curriculum\Catalog;

use App\Services\Curriculum\Reference\ProgramManifest;
use App\Services\Curriculum\Import\CurriculumImportStore;
use Illuminate\Support\Facades\Log;
use Throwable;

class CatalogRepository
{
    public function __construct(private ProgramManifest $manifest)
    {
    }

    public function load(): array
    {
        try {
            return app(CurriculumImportStore::class)->appendToCatalog([
                ...$this->manifest->reference(),
                'curricula' => [],
                'subjects' => [],
                'status' => 'available',
                'message' => '',
            ]);
        } catch (Throwable $exception) {
            Log::error('Curriculum catalog files could not be loaded.', [
                'operation' => 'load_catalog', 'exception' => get_class($exception),
            ]);

            return [
                'colleges' => [], 'departments' => [], 'programs' => [],
                'curricula' => [], 'subjects' => [], 'status' => 'unavailable',
                'message' => 'The curriculum catalog could not be loaded. Try again or contact the module administrator.',
            ];
        }
    }
}
