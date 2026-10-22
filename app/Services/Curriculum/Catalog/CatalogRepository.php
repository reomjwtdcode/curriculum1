<?php

namespace App\Services\Curriculum\Catalog;

use App\Services\Curriculum\Access\CurriculumAccess;
use App\Services\Curriculum\Import\CurriculumImportStore;
use App\Services\Curriculum\Reference\ProgramManifest;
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
            $reference = $this->manifest->reference();
            $user = auth()->user();
            if ($user && $user->hasPermissionTo('curricula.view-assigned')
                && ! $user->hasAnyPermission(['curricula.view-approved', 'curricula.view-all'])) {
                $access = app(CurriculumAccess::class);
                $reference['programs'] = array_values(array_filter($reference['programs'], fn ($program) => $access->assigned($user, $program['id'])));
                $colleges = array_column($reference['programs'], 'college_id');
                $reference['colleges'] = array_values(array_filter($reference['colleges'], fn ($college) => in_array($college['id'], $colleges, true)));
                $reference['departments'] = array_values(array_filter($reference['departments'], fn ($department) => in_array($department['college_id'], $colleges, true)));
            }
            return app(CurriculumImportStore::class)->appendToCatalog([
                ...$reference,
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
