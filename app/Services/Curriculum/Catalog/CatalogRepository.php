<?php

namespace App\Services\Curriculum\Catalog;

use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\CurriculumPublication;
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
        return $this->build(null);
    }

    /**
     * Like load(), but with only the versions of one curriculum's series (its "newer version" notes and remarks only
     * look within a series, so they come out the same). For pages about a single curriculum, such as the PDFs.
     * An unknown ID gives a catalog without curricula.
     */
    public function loadSeriesOf(string $id): array
    {
        return $this->build(function () use ($id) {
            $series = CurriculumPublication::where('record_id', $id)->value('series_id')
                ?? CurriculumProposal::where('record_id', $id)->value('series_id');

            return $series === null ? [] : [$series];
        });
    }

    /**
     * @param \Closure(): list<string>|null $seriesIds which series to load (null = every series); runs inside the
     *                                               try, so a database failure gives "unavailable" like any other
     */
    private function build(?\Closure $seriesIds): array
    {
        try {
            $seriesIds = $seriesIds === null ? null : $seriesIds();
            $reference = $this->manifest->reference();
            $user = auth()->user();
            if ($user && $user->can('curricula.view-assigned')
                && ! $user->canAny(['curricula.view-approved', 'curricula.view-all'])) {
                // One assignment rule for the whole list (AccessScope loads what it needs once, not per program).
                $assigned = $this->accessScope->programKeys($user);
                $reference['programs'] = array_values(array_filter(
                    $reference['programs'],
                    fn ($program) => in_array($program['id'], $assigned, true),
                ));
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
            ], $seriesIds);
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
