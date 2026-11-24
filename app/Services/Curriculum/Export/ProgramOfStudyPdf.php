<?php

namespace App\Services\Curriculum\Export;

use App\Data\Curriculum\PdfDocument;
use App\Services\Curriculum\Approval\SemesterComments;
use App\Services\Curriculum\Catalog\CatalogExplorer;
use Illuminate\Support\Carbon;

/**
 * The Program of Study PDF on the CLSU template, in either version (ProgramOfStudyVersion): semester tables with a
 * NOTE row each, then the elective courses. The program components (PEOs, outcomes, curriculum map) are not printed.
 */
class ProgramOfStudyPdf
{
    public function __construct(
        private readonly PdfSupport $support,
        private readonly CatalogExplorer $explorer,
        private readonly ProgramOfStudyPageFrame $frame,
        private readonly SemesterComments $semesterComments,
    ) {
    }

    /** Builds one version of a curriculum's Program of Study; who may download it is that version's Gate. */
    public function make(string $id, ProgramOfStudyVersion $version = ProgramOfStudyVersion::Final): PdfDocument
    {
        ['catalog' => $catalog, 'record' => $record] = $this->support->record($id, $version->ability());
        $isFinal = $version === ProgramOfStudyVersion::Final;
        $oad = $record['oad_details'] ?? [];
        $pdf = $this->support->dompdf();
        $this->frame->registerFonts($pdf);
        $footerLines = $this->frame->footerLines($pdf, (string) config('curriculum.program_of_study_form_code'));
        $pdf->loadHtml(view('curriculum.shared.catalog.program-of-study-pdf', [
            ...$this->explorer->groupChecklist($catalog['subjects'], $id),
            'record' => $record,
            'isFinal' => $isFinal,
            'bor' => $oad['bor_resolution'] ?? null,
            'chedNotedOn' => filled($oad['ched_noted_on'] ?? null) ? Carbon::parse($oad['ched_noted_on'])->format('m-d-Y') : null,
            // The Chair's semester comments print only on the version sent to CHED (MD/30_Semester_Comments.md).
            'notes' => $isFinal ? [] : $this->semesterComments->forRecord($id),
            'footerMargin' => $this->frame->bottomMargin($footerLines),
        ])->render());
        $pdf->render();
        $this->frame->draw($pdf, $footerLines);

        return new PdfDocument($pdf->output(), $isFinal
            ? $this->support->filename($record, 'program-of-study')
            : $this->support->unversionedFilename($record, 'program-of-study-for-ched'));
    }
}
