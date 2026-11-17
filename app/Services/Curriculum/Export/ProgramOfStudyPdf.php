<?php

namespace App\Services\Curriculum\Export;

use App\Data\Curriculum\PdfDocument;
use App\Services\Curriculum\Catalog\CatalogExplorer;
use App\Services\Curriculum\Validation\CurriculumMap;
use App\Services\Curriculum\Validation\ProgramOutcomes;

/** The Program of Study PDF (OVPAA / CHED notation). */
class ProgramOfStudyPdf
{
    public function __construct(
        private readonly PdfSupport $support,
        private readonly CatalogExplorer $explorer,
        private readonly ProgramOfStudyPageFrame $programOfStudyPageFrame,
        private readonly CurriculumMap $curriculumMap,
        private readonly ProgramOutcomes $programOutcomes,
    ) {
    }

    /** Builds the Program of Study PDF of an approved curriculum. */
    public function make(string $id): PdfDocument
    {
        ['catalog' => $catalog, 'record' => $record] = $this->support->approvedRecord($id);
        $values = $this->explorer->groupChecklist($catalog['subjects'], $id);
        $pdf = $this->support->dompdf();
        $frame = $this->programOfStudyPageFrame;
        $footerLines = $frame->footerLines($pdf, $record);
        $pdf->loadHtml(view('curriculum.shared.catalog.program-of-study-pdf', [
            'footerMargin' => max(78, 52 + count($footerLines) * 11),
            ...$values, 'record' => $record,
            'curriculumMap' => $this->curriculumMap->forDisplay(
                $record['curriculum_map'] ?? [],
                array_values(array_filter($catalog['subjects'], fn ($row) => $row['curriculum_id'] === $id)),
                $record['program_outcomes'] ?? [],
                $record['program_objectives'] ?? [],
            ),
            'programObjectives' => $this->programOutcomes->objectivesForDisplay($record['program_objectives'] ?? []),
            'outcomeGroups' => $this->programOutcomes->forDisplay(
                $record['program_outcomes'] ?? [],
                $record['base_program_name'] ?? $record['program_name'],
                $record['program_objectives']['sections'] ?? null,
            ),
        ])->render());
        $pdf->render();
        $frame->draw($pdf, $footerLines);

        return new PdfDocument($pdf->output(), $this->support->filename($record, 'program-of-study'));
    }
}
