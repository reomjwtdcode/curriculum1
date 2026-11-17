<?php

namespace App\Services\Curriculum\Export;

use Dompdf\Dompdf;

/** Program of Study page frame: the CLSU letterhead at the top and the program/major/year footer on every page. */
class ProgramOfStudyPageFrame
{
    /** The footer text (program, major, effective year) wrapped to the page width. */
    public function footerLines(Dompdf $pdf, array $record): array
    {
        $text = $record['base_program_name'] ?? $record['program_name'];
        if (!empty($record['major_name'])) {
            $text .= ' - '.$record['major_name'];
        }
        if (filled($record['effective_year'] ?? null)) {
            $text .= ', Effective AY '.$record['effective_year'];
        }
        $metrics = $pdf->getFontMetrics();
        $font = $metrics->getFont('DejaVu Sans', 'normal');
        $width = $pdf->getCanvas()->get_width() - 83 - 68;
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim($text)) as $word) {
            $next = $line === '' ? $word : $line.' '.$word;
            if ($metrics->getTextWidth($next, $font, 8) <= $width) {
                $line = $next;
                continue;
            }
            if ($line !== '') {
                $lines[] = $line;
            }
            $line = '';
            foreach (mb_str_split($word) as $character) {
                if ($metrics->getTextWidth($line.$character, $font, 8) > $width) {
                    $lines[] = $line;
                    $line = '';
                }
                $line .= $character;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }

        return $lines;
    }

    /** Draws the letterhead and footer on every page. */
    public function draw(Dompdf $pdf, array $footerLines): void
    {
        $pdf->getCanvas()->page_script(function ($pageNumber, $pageCount, $canvas, $metrics) use ($footerLines) {
            $width = $canvas->get_width() - 83 - 68;
            $canvas->image(public_path('images/clsu-pdf-letterhead.jpeg'), 83, 32, $width, $width * 288 / 1620);
            $font = $metrics->getFont('DejaVu Sans', 'normal');
            $top = $canvas->get_height() - 32 - count($footerLines) * 11;
            foreach ($footerLines as $index => $line) {
                $x = $canvas->get_width() - 68 - $metrics->getTextWidth($line, $font, 8);
                $canvas->text($x, $top + $index * 11, $line, $font, 8);
            }
        });
    }
}
