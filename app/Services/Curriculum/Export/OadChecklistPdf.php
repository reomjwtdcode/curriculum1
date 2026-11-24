<?php

namespace App\Services\Curriculum\Export;

use App\Data\Curriculum\PdfDocument;

/** The Office of Admissions (OAD) Checklist PDF, laid out like form ACA.OAD.YYY.F.183. */
class OadChecklistPdf
{
    public function __construct(
        private readonly PdfSupport $support,
        private readonly OadChecklistRows $rows,
        private readonly OadPageFrame $frame,
    ) {
    }

    /** Builds the OAD Checklist PDF of an approved curriculum. */
    public function make(string $id): PdfDocument
    {
        ['catalog' => $catalog, 'record' => $record] = $this->support->record($id, 'download-curriculum');
        $subjects = array_values(array_filter($catalog['subjects'], fn ($row) => $row['curriculum_id'] === $id));
        $oad = $record['oad_details'] ?? ['bor_resolution' => null, 'form_code' => null, 'complete' => false];
        $pdf = $this->support->dompdf();
        $this->frame->registerFonts($pdf);
        $footerLines = $this->frame->footerLines($pdf, $oad['form_code']);
        $checklist = $this->rows->build($subjects);
        $pdf->loadHtml(view('curriculum.shared.catalog.oad-checklist-pdf', [
            'record' => $record,
            'oad' => $oad,
            'checklist' => $checklist,
            'footerMargin' => $this->frame->bottomMargin($footerLines),
            'firstPageMargin' => $this->frame->firstPageMargin($footerLines),
        ])->render());
        $pdf->render();
        $unitsLine = 'Total No. of Units: '.$checklist['total_units']
            .($checklist['has_missing_units'] ? ' (Some units not recorded)' : '');
        $this->frame->draw($pdf, $footerLines, $unitsLine);

        return new PdfDocument($pdf->output(), $this->support->filename($record, 'oad-checklist'));
    }
}
