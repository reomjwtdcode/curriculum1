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
    ) {
    }

    public function make(string $id): PdfDocument
    {
        ['catalog' => $catalog, 'record' => $record] = $this->support->approvedRecord($id);
        $values = $this->explorer->groupChecklist($catalog['subjects'], $id);
        $pdf = $this->support->dompdf();
        $frame = app(ProgramOfStudyPageFrame::class);
        $footerLines = $frame->footerLines($pdf, $record);
        $pdf->loadHtml(view('curriculum.shared.catalog.program-of-study-pdf', [
            'footerMargin' => max(78, 52 + count($footerLines) * 11),
            ...$values, 'record' => $record,
            'curriculumMap' => app(CurriculumMap::class)->forDisplay(
                $record['curriculum_map'] ?? [],
                array_values(array_filter($catalog['subjects'], fn ($row) => $row['curriculum_id'] === $id)),
                $record['program_outcomes'] ?? [],
                $record['program_objectives'] ?? [],
            ),
            'programObjectives' => app(ProgramOutcomes::class)->objectivesForDisplay($record['program_objectives'] ?? []),
            'outcomeGroups' => app(ProgramOutcomes::class)->forDisplay(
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
