<?php

namespace App\Services\Curriculum\Import;

use App\Services\Curriculum\Validation\CurriculumMap;
use App\Services\Curriculum\Validation\ProgramOutcomes;

/**
 * The live preview beside the entry page's editors: the editor's unsaved state, run through the same validation and
 * display code as the curriculum page (CatalogPageFactory) and rendered with the same Blade partials.
 * Reads and writes nothing; invalid input throws ValidationException (the pane then shows "Preview paused").
 */
class EntryPreview
{
    public function __construct(
        private readonly ProgramOutcomes $programOutcomes,
        private readonly CurriculumMap $curriculumMap,
    ) {
    }

    /** HTML for the Curriculum map pane; $input['subjects'] is the checklist as [{row_key, title}]. */
    public function map(array $input): string
    {
        [$objectives, $outcomes] = $this->programComponents($input);
        $subjects = $input['subjects'] ?? [];
        $map = $this->curriculumMap->validate($input['curriculumMap'] ?? [], $subjects, $outcomes, $objectives, false);

        return view('curriculum.shared.entry.preview.map', [
            'mapView' => $this->curriculumMap->forDisplay($map, $subjects, $outcomes, $objectives),
        ])->render();
    }

    /** HTML for the Program components pane. */
    public function components(array $input): string
    {
        [$objectives, $outcomes] = $this->programComponents($input);

        return view('curriculum.shared.entry.preview.components', [
            'programObjectives' => $this->programOutcomes->objectivesForDisplay($objectives),
            'outcomeGroups' => $this->programOutcomes->forDisplay(
                $outcomes,
                filled($input['programName'] ?? null) ? $input['programName'] : 'the selected program',
                $objectives['sections'] ?? null,
            ),
        ])->render();
    }

    /** @return array{0: array, 1: array} the cleaned objectives and outcomes (draft rules, not submission rules) */
    private function programComponents(array $input): array
    {
        $objectives = $input['programObjectives'] ?? [];

        return [
            $this->programOutcomes->validateObjectives($objectives),
            $this->programOutcomes->validate($input['programOutcomes'] ?? [], false, $objectives),
        ];
    }
}
