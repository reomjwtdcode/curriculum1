<?php

namespace App\Services\Curriculum\Export;

use Dompdf\Dompdf;

/**
 * OAD Checklist font and footer.
 * - Font: Arimo (same widths as Arial, used by the official form; SIL OFL, public/fonts/arimo/).
 * - Footer on every page: form code on the left, validity note on the right. A long form code wraps onto extra
 *   lines (growing upward) instead of running into the note.
 */
class OadPageFrame
{
    public const FONT = 'Arimo';

    public const MARGIN_X = 40;

    public const VALIDITY = 'Not valid without seal or with erasure or alteration.';

    private const FONT_FILES = [
        'Regular' => ['weight' => 'normal', 'style' => 'normal'],
        'Bold' => ['weight' => 'bold', 'style' => 'normal'],
        'Italic' => ['weight' => 'normal', 'style' => 'italic'],
    ];

    private const FONT_SIZE = 7;

    private const LINE_HEIGHT = 9;

    private const BOTTOM = 30;

    private const GAP = 12;

    /** Height (pt) reserved at the bottom of page 1 for the Name / Total units / Prepared by block. */
    private const FIRST_PAGE_BLOCK = 56;

    private const BLOCK_FONT_SIZE = 7.5;

    /** Makes Arimo available to this Dompdf instance (copied once into the font folder, then reused). */
    public function registerFonts(Dompdf $pdf): void
    {
        foreach (self::FONT_FILES as $file => $style) {
            $pdf->getFontMetrics()->registerFont(
                ['family' => self::FONT, ...$style],
                public_path('fonts/arimo/Arimo-'.$file.'.ttf'),
            );
        }
    }

    /** @return list<string> the form code (or "Form code pending") wrapped to fit beside the validity note */
    public function footerLines(Dompdf $pdf, ?string $formCode): array
    {
        $metrics = $pdf->getFontMetrics();
        $font = $this->footerFont($pdf);
        $width = $this->formCodeWidth($pdf);
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim($formCode ?? 'Form code pending'), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $next = $line === '' ? $word : $line.' '.$word;
            if ($metrics->getTextWidth($next, $font, self::FONT_SIZE) <= $width) {
                $line = $next;

                continue;
            }
            if ($line !== '') {
                $lines[] = $line;
            }
            $line = '';
            foreach (mb_str_split($word) as $character) {
                if ($line !== '' && $metrics->getTextWidth($line.$character, $font, self::FONT_SIZE) > $width) {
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

    /** Space left of the validity note for the form code. */
    public function formCodeWidth(Dompdf $pdf): float
    {
        return $pdf->getCanvas()->get_width() - 2 * self::MARGIN_X - self::GAP
            - $pdf->getFontMetrics()->getTextWidth(self::VALIDITY, $this->footerFont($pdf), self::FONT_SIZE);
    }

    /** The footer font file, as Dompdf's text measuring and drawing expect it. */
    public function footerFont(Dompdf $pdf): string
    {
        $this->registerFonts($pdf);

        return $pdf->getFontMetrics()->getFont(self::FONT, 'italic');
    }

    /** Page bottom margin (pt) that keeps body text clear of the footer lines. */
    public function bottomMargin(array $lines): int
    {
        return max(52, self::BOTTOM + 22 + (count($lines) - 1) * self::LINE_HEIGHT);
    }

    /** Page 1 bottom margin (pt): the footer plus room for the Name / Prepared by block. */
    public function firstPageMargin(array $lines): int
    {
        return $this->bottomMargin($lines) + self::FIRST_PAGE_BLOCK;
    }

    /**
     * @param list<string> $lines footer form-code lines (footerLines())
     * @param string $unitsLine e.g. "Total No. of Units: 146", drawn in the page 1 block
     */
    public function draw(Dompdf $pdf, array $lines, string $unitsLine): void
    {
        $font = $this->footerFont($pdf);
        $blockFont = $pdf->getFontMetrics()->getFont(self::FONT, 'normal');
        $blockTop = $this->firstPageMargin($lines) - 10;
        $pdf->getCanvas()->page_script(function ($pageNumber, $pageCount, $canvas, $metrics) use ($lines, $font, $blockFont, $blockTop, $unitsLine) {
            if ($pageNumber === 1) {
                $this->drawFirstPageBlock($canvas, $metrics, $blockFont, $canvas->get_height() - $blockTop, $unitsLine);
            }
            $y = $canvas->get_height() - self::BOTTOM;
            $top = $y - (count($lines) - 1) * self::LINE_HEIGHT;
            foreach ($lines as $index => $line) {
                $canvas->text(self::MARGIN_X, $top + $index * self::LINE_HEIGHT, $line, $font, self::FONT_SIZE);
            }
            $x = $canvas->get_width() - self::MARGIN_X - $metrics->getTextWidth(self::VALIDITY, $font, self::FONT_SIZE);
            $canvas->text($x, $y, self::VALIDITY, $font, self::FONT_SIZE);
        });
    }

    /**
     * Bottom of page 1, as on the official form:
     *                                                   Prepared by:
     *   Name: ____________________________        ______________________
     *   Total No. of Units: 146                     Records-in-Charge
     */
    private function drawFirstPageBlock($canvas, $metrics, string $font, float $top, string $unitsLine): void
    {
        $width = $canvas->get_width();
        $left = self::MARGIN_X;
        $right = $width - self::MARGIN_X;
        $signatureStart = $left + ($right - $left) * 0.62;
        $lineY = $top + 26;
        $black = [0, 0, 0];

        $canvas->text($signatureStart, $top, 'Prepared by:', $font, self::BLOCK_FONT_SIZE);
        $canvas->text($left, $top + 17, 'Name:', $font, self::BLOCK_FONT_SIZE);
        $canvas->line($left + 30, $lineY, $left + ($right - $left) * 0.55, $lineY, $black, 0.5);
        $canvas->line($signatureStart, $lineY, $right, $lineY, $black, 0.5);
        $canvas->text($left, $top + 30, $unitsLine, $font, self::BLOCK_FONT_SIZE);
        $label = 'Records-in-Charge';
        $labelX = ($signatureStart + $right - $metrics->getTextWidth($label, $font, self::BLOCK_FONT_SIZE)) / 2;
        $canvas->text($labelX, $top + 30, $label, $font, self::BLOCK_FONT_SIZE);
    }
}
