<?php

namespace App\Services\Curriculum\Export;

use Dompdf\Dompdf;

/**
 * Program of Study page frame (both versions), drawn after layout so continued tables get it too:
 * - the CLSU letterhead at the top of every page;
 * - footer: the form code on the left (wrapping onto extra lines, growing upward) and "Page X of Y" on the right.
 * Font: Libre Franklin, as the templates use (SIL OFL, public/fonts/libre-franklin/).
 */
class ProgramOfStudyPageFrame
{
    public const FONT = 'Libre Franklin';

    public const MARGIN_LEFT = 83;

    public const MARGIN_RIGHT = 68;

    private const FONT_FILES = [
        'Regular' => ['weight' => 'normal', 'style' => 'normal'],
        'Bold' => ['weight' => 'bold', 'style' => 'normal'],
        'Italic' => ['weight' => 'normal', 'style' => 'italic'],
    ];

    private const FONT_SIZE = 8;

    private const LINE_HEIGHT = 11;

    private const BOTTOM = 32;

    /** Room kept free on the right of the form code for the longest page number label. */
    private const PAGE_LABEL_WIDTH = 80;

    /** Makes Libre Franklin available to this Dompdf instance (copied once into the font folder, then reused). */
    public function registerFonts(Dompdf $pdf): void
    {
        foreach (self::FONT_FILES as $file => $style) {
            $pdf->getFontMetrics()->registerFont(
                ['family' => self::FONT, ...$style],
                public_path('fonts/libre-franklin/LibreFranklin-'.$file.'.ttf'),
            );
        }
    }

    /** @return list<string> the form code wrapped to fit beside the page number (call after registerFonts) */
    public function footerLines(Dompdf $pdf, string $formCode): array
    {
        $metrics = $pdf->getFontMetrics();
        $font = $metrics->getFont(self::FONT, 'normal');
        $width = $pdf->getCanvas()->get_width() - self::MARGIN_LEFT - self::MARGIN_RIGHT - self::PAGE_LABEL_WIDTH;
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim($formCode), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $next = $line === '' ? $word : $line.' '.$word;
            if ($metrics->getTextWidth($next, $font, self::FONT_SIZE) <= $width) {
                $line = $next;
                continue;
            }
            if ($line !== '') {
                $lines[] = $line;
            }
            // A single word wider than the line is split by character.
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

    /** The page's bottom margin (pt): at least 78, more when the form code wraps. */
    public function bottomMargin(array $footerLines): int
    {
        return max(78, 52 + count($footerLines) * self::LINE_HEIGHT);
    }

    /** Draws the letterhead and footer on every page. */
    public function draw(Dompdf $pdf, array $footerLines): void
    {
        $pdf->getCanvas()->page_script(function ($pageNumber, $pageCount, $canvas, $metrics) use ($footerLines) {
            $width = $canvas->get_width() - self::MARGIN_LEFT - self::MARGIN_RIGHT;
            $canvas->image(public_path('images/clsu-pdf-letterhead.jpeg'), self::MARGIN_LEFT, 32, $width, $width * 288 / 1620);
            $font = $metrics->getFont(self::FONT, 'normal');
            $lines = $footerLines === [] ? [''] : $footerLines;
            $top = $canvas->get_height() - self::BOTTOM - count($lines) * self::LINE_HEIGHT;
            foreach ($lines as $index => $line) {
                $canvas->text(self::MARGIN_LEFT, $top + $index * self::LINE_HEIGHT, $line, $font, self::FONT_SIZE);
            }
            // The page number sits on the last footer line, right-aligned.
            $label = 'Page '.$pageNumber.' of '.$pageCount;
            $x = $canvas->get_width() - self::MARGIN_RIGHT - $metrics->getTextWidth($label, $font, self::FONT_SIZE);
            $canvas->text($x, $top + (count($lines) - 1) * self::LINE_HEIGHT, $label, $font, self::FONT_SIZE);
        });
    }
}
