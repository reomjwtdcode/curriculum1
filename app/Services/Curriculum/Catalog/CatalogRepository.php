<?php

namespace App\Services\Curriculum\Catalog;

use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Support\Facades\Log;
use Throwable;

class CatalogRepository
{
    public function __construct(
        private ProgramManifest $manifest,
        private SavedCurricula $savedCurricula,
        private readonly AccessScope $accessScope,
    ) {
    }

    /** The program list plus every saved curriculum this user may see; "unavailable" if loading fails. */
    public function load(): array
    {
        try {
            $reference = $this->manifest->reference();
            $user = auth()->user();
            if ($user && $user->can('curricula.view-assigned')
                && ! $user->canAny(['curricula.view-approved', 'curricula.view-all'])) {
                $access = $this->accessScope;
                $reference['programs'] = array_values(array_filter($reference['programs'], fn ($program) => $access->assigned($user, $program['id'])));
                $colleges = array_column($reference['programs'], 'college_id');
                $reference['colleges'] = array_values(array_filter($reference['colleges'], fn ($college) => in_array($college['id'], $colleges, true)));
                $reference['departments'] = array_values(array_filter(
                    $reference['departments'],
                    fn ($department) => in_array($department['college_id'], $colleges, true),
                ));
            }
            return $this->savedCurricula->addTo([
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
