<?php

namespace App\Services\Curriculum\Export;

use App\Data\Curriculum\PdfDocument;
use App\Services\Curriculum\ChangeLog\ChangeLogSheet;
use Illuminate\Support\Str;

/** The change log (logsheet) of a curriculum as an A4 landscape PDF with the CLSU letterhead. */
class ChangeLogPdf
{
    public function __construct(
        private readonly PdfSupport $support,
        private readonly ChangeLogSheet $sheet,
    ) {
    }

    /** Builds the change log PDF of the curriculum's series (the page's rule plus curricula.download). */
    public function make(string $id): PdfDocument
    {
        $sheet = $this->sheet->for($id, 'downloadChangeLog');
        $pdf = $this->support->dompdf();
        $pdf->setPaper('A4', 'landscape');
        $pdf->loadHtml(view('curriculum.shared.change-log.pdf', [
            ...$sheet, 'generatedAt' => now()->timezone(config('app.timezone')),
        ])->render());
        $pdf->render();
        $pdf->getCanvas()->page_script(function ($pageNumber, $pageCount, $canvas, $metrics) {
            // The letterhead is 1620 × 288 px; drawn 420 pt wide, centred.
            $canvas->image(public_path('images/clsu-pdf-letterhead.jpeg'), ($canvas->get_width() - 420) / 2, 24, 420, 420 * 288 / 1620);
            $font = $metrics->getFont('DejaVu Sans', 'normal');
            $text = 'Page '.$pageNumber.' of '.$pageCount;
            $canvas->text($canvas->get_width() - 48 - $metrics->getTextWidth($text, $font, 8), $canvas->get_height() - 30, $text, $font, 8);
        });

        return new PdfDocument($pdf->output(), substr(Str::slug($sheet['program']), 0, 100).'-change-log.pdf');
    }
}
