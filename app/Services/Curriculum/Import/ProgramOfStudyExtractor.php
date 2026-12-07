<?php

namespace App\Services\Curriculum\Import;

use Illuminate\Validation\ValidationException;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Page;
use Smalot\PdfParser\Parser;
use Throwable;

class ProgramOfStudyExtractor
{
    private const ORDINALS = [
        'first' => 1,
        'second' => 2,
        'third' => 3,
        'fourth' => 4,
        'fifth' => 5,
        'sixth' => 6,
    ];

    /** Reads the Program of Study table rows from a PDF's text (pages limited to the given range). */
    public function extract(string $path, ?int $startPage, ?int $endPage): array
    {
        try {
            $config = new Config();
            $config->setDataTmFontInfoHasToBeIncluded(true);
            $document = (new Parser([], $config))->parseFile($path);
            $pages = array_values($document->getPages());
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'pdf' => 'This PDF could not be read. Check that it is valid, unencrypted, and contains selectable text.',
            ]);
        }

        $pageCount = count($pages);
        $maximum = (int) config('curriculum_imports.max_pages');
        if ($pageCount > $maximum) {
            throw ValidationException::withMessages(['pdf' => "This PDF exceeds the {$maximum}-page limit."]);
        }
        $selectedPages = $this->selectPages($pages, $startPage, $endPage);
        $layout = $this->detectLayout($selectedPages);
        $result = $this->parsePages($selectedPages, $layout);
        $result['pages'] = array_keys($selectedPages);
        $result['page_count'] = $pageCount;

        return $result;
    }

    private function selectPages(array $pages, ?int $startPage, ?int $endPage): array
    {
        if (($startPage === null) !== ($endPage === null)) {
            throw ValidationException::withMessages(['pdf' => 'Enter both the first and last Program of Study pages.']);
        }
        if ($startPage !== null) {
            if ($startPage < 1 || $endPage < $startPage || $endPage > count($pages)) {
                throw ValidationException::withMessages([
                    'pdf' => 'The page range is outside this PDF. Use PDF page numbers starting at 1.',
                ]);
            }

            return collect(range($startPage, $endPage))
                ->mapWithKeys(fn ($pageNumber) => [$pageNumber => $pages[$pageNumber - 1]])
                ->all();
        }

        $selected = [];
        $section = null;
        foreach ($pages as $index => $page) {
            $content = $page->getText();
            if ($section === null) {
                if (! preg_match('/^\s*(\d+(?:\.\d+)*\.?)?\s*Program\s+of\s+Study\s*$/imu', $content, $heading)) {
                    continue;
                }
                $section = isset($heading[1]) ? rtrim($heading[1], '.') : '';
            } elseif (preg_match('/^\h*\d+\.\d+(?:\.\d+)*\.?\h+[A-Za-z]/mu', $content)) {
                if (! preg_match('/^\h*\d+(?:\.\d+)*\.?\h*Program\h+of\h+Study\h*$/imu', $content)) {
                    break;
                }
            }
            $selected[$index + 1] = $page;
        }
        if ($section === null) {
            // Standalone checklists omit the section heading but repeat table and term headings.
            foreach ($pages as $index => $page) {
                $text = $page->getText();
                $electivePage = $selected !== [] && isset($selected[$index])
                    && preg_match('/\bprofessional\s+electives\b|\blist of\b.*\belectives?\b/iu', $text);
                if (! $electivePage && ! preg_match('/\b(first|second|third|fourth|[1-6])\s+(year|semester)\b/iu', $text)) {
                    continue;
                }
                try {
                    $this->detectLayout([$page]);
                    $selected[$index + 1] = $page;
                } catch (ValidationException) {
                    // Do not include unrelated tables or prose in the fallback.
                }
            }
        }
        if ($selected === []) {
            throw ValidationException::withMessages([
                'pdf' => 'Program of Study was not found. Enter its PDF page range. Scanned PDFs need a selectable text layer.',
            ]);
        }

        return $selected;
    }

    private function detectLayout(array $pages): array
    {
        $fragments = collect($pages)->flatMap(fn (Page $page) => $this->fragments($page));
        $codeHeader = $this->firstX($fragments, fn ($text) => preg_match('/^(catalog(?:ue)?|course|subject)$/iu', $text));
        $titleHeader = $this->firstX($fragments, fn ($text) => preg_match('/^(descriptive(?:\s+title)?|description|title)$/iu', $text));
        $lecture = $this->firstX($fragments, fn ($text) => preg_match('/^(lec(?:ture)?\.?)$/iu', $text));
        $laboratory = $this->firstX($fragments, fn ($text) => preg_match('/^(lab(?:oratory)?\.?)$/iu', $text));
        $prerequisite = $this->firstX($fragments, fn ($text) => preg_match('/^pre[- ]?requisite$/iu', $text));
        $unitCandidates = $fragments
            ->filter(fn ($fragment) => preg_match('/^(total|units?|credits?)$/iu', $fragment['text']))
            ->pluck('x')
            ->filter(fn ($x) => $titleHeader !== null && $x > $titleHeader + 60
                && ($prerequisite === null || $x < $prerequisite))
            ->sort()
            ->values();
        $units = $this->firstX($fragments->filter(fn ($fragment) => $fragment['x'] > ($laboratory ?? $titleHeader) + 10
            && ($prerequisite === null || $fragment['x'] < $prerequisite)), fn ($text) => preg_match('/^total(?:\s+units)?$/iu', $text))
            ?? $unitCandidates->last();
        if ($codeHeader === null || $titleHeader === null || $units === null) {
            throw ValidationException::withMessages([
                'pdf' => 'The Program of Study table columns were not recognized. Enter the exact page range or use a supported table-based PDF.',
            ]);
        }
        $codeTitleBoundary = ($codeHeader + $titleHeader) / 2;
        // Centered headers can sit far to the right of the actual title cell.
        $courseLines = $fragments->filter(fn ($fragment) => $fragment['x'] < $codeHeader
            && preg_match('/^[A-Z]+\s*\d+[A-Z]*\b/u', $fragment['text']));
        $titleStart = $fragments->filter(fn ($fragment) => $fragment['x'] > $codeHeader
            && $fragment['x'] < $titleHeader
            && $courseLines->contains(fn ($code) => abs($code['y'] - $fragment['y']) < 1))
            ->min('x');
        if ($titleStart !== null && $fragments->contains(fn ($fragment) => preg_match('/^descriptive\s+title$/iu', $fragment['text']))) {
            $codeTitleBoundary = min($codeTitleBoundary, ($codeHeader + $titleStart) / 2);
        }
        $titleEnd = ($lecture ?? $units) - 10;
        $prerequisiteStart = $prerequisite === null
            ? $units + 35
            : $units + (($prerequisite - $units) * 0.35);

        return compact(
            'codeTitleBoundary',
            'titleEnd',
            'lecture',
            'laboratory',
            'units',
            'prerequisite',
            'prerequisiteStart',
        );
    }

    private function firstX($fragments, callable $matches): ?float
    {
        $fragment = $fragments->first(fn ($fragment) => $matches($fragment['text']));

        return $fragment === null ? null : $fragment['x'];
    }

    private function parsePages(array $pages, array $layout): array
    {
        $subjects = [];
        $totals = [];
        $warnings = [];
        $sourceRows = [];
        $year = null;
        $semester = null;
        $electiveMode = false;
        $group = null;
        $current = null;

        foreach ($pages as $pageNumber => $page) {
            // Continuation pages may resize the columns. Retain the preceding layout only when headers are absent.
            try {
                $layout = $this->detectLayout([$page]);
            } catch (ValidationException) {
                // A table can continue onto a page without repeating its headers.
            }
            $lines = $this->lines($page, $layout);
            if ($layout['laboratory'] === null) {
                $warnings[] = ['page' => $pageNumber, 'message' => 'No Lab column is printed on this page. '
                    .'All printed total units are assigned to lecture and laboratory units are zero; original source cells remain unchanged.'];
            }
            foreach ($lines as $lineIndex => $line) {
                $sourceRows[] = ['page' => $pageNumber, 'cells' => $line['cells']];
                if (preg_match('/^\[\d+(?:\.\d+)?\]$/', $line['cells']['units'])) {
                    $warnings[] = [
                        'page' => $pageNumber,
                        'message' => 'The PDF prints '.$line['cells']['units'].' as bracketed units. The numeric value is captured; '
                            .'verify whether these units count toward the printed semester total. The original notation is retained in the source rows.',
                    ];
                }
                $joined = $line['text'];
                if ($this->isHeader($joined)) {
                    continue;
                }

                $newYear = $this->placement($joined, 'year');
                $placementText = $joined.' '.($lines[$lineIndex + 1]['text'] ?? '');
                $newSemester = $this->placement($placementText, 'semester');
                if ($newYear === null && $this->placement($joined, 'semester') === null
                    && ! preg_match('/^(first|second|third|fourth|mid)\s*$/iu', trim($joined))) {
                    $newSemester = null;
                }
                if ($newYear !== null || $newSemester !== null) {
                    $this->finishRow($current, $subjects, $warnings);
                    if ($newYear !== null) {
                        $year = $newYear;
                        $semester = null;
                        $electiveMode = false;
                        $group = null;
                    }
                    if ($newSemester !== null) {
                        $semester = $newSemester;
                    }

                    continue;
                }
                // A major or specialization heading names the group printed under it: "MAJOR IN …" (BSIT)
                // or a numbered heading such as "1. Construction and Management Engineering (CME)" (BSCE).
                if ($line['cells']['units'] === ''
                    && preg_match('/^(?:MAJOR IN\b|\d+\.\h+\S)/iu', $joined)
                    && preg_match('/^professional\s+electives\b/iu', $lines[$lineIndex + 1]['text'] ?? '')) {
                    $this->finishRow($current, $subjects, $warnings);
                    $electiveMode = true;
                    $group = $joined;

                    continue;
                }
                if (preg_match('/^professional\s+electives\b/iu', $joined)) {
                    $this->finishRow($current, $subjects, $warnings);
                    $electiveMode = true;
                    $group ??= $joined;

                    continue;
                }
                if (preg_match('/\blist of\b.*\belectives?\b|^elective (options|courses)/iu', $joined)) {
                    $this->finishRow($current, $subjects, $warnings);
                    $electiveMode = true;
                    $group = $joined;

                    continue;
                }
                if ($electiveMode && $this->isElectiveGroup($line)) {
                    $this->finishRow($current, $subjects, $warnings);
                    $group = $joined;

                    continue;
                }
                if ($this->isTotalLine($line)) {
                    $this->finishRow($current, $subjects, $warnings);
                    $units = $this->number($line['cells']['units']);
                    if (! $electiveMode && $units !== null) {
                        $totals[] = [
                            'year_level' => $year,
                            'semester' => $semester,
                            'units' => $units,
                            'page' => $pageNumber,
                        ];
                    }

                    continue;
                }

                if ($current !== null
                    && preg_match('/^\([^)]*\bElec(?:tive)?\s*\d+\)$/iu', trim($line['cells']['code']))
                    && collect($line['cells'])->except('code')->every(fn ($value) => trim($value ?? '') === '')) {
                    $this->appendLine($current, $line['cells']);

                    continue;
                }

                if ($this->startsDelayedCodeRow($line)) {
                    $this->finishRow($current, $subjects, $warnings);
                    $current = $this->newRow($electiveMode, $year, $semester, $group, $pageNumber, $layout);
                    $this->appendLine($current, $line['cells']);

                    continue;
                }

                if ($current !== null && $current['code'] === '' && trim($line['cells']['code']) !== '') {
                    $this->appendLine($current, $line['cells']);

                    continue;
                }

                $nextCode = $lines[$lineIndex + 1]['cells']['code'] ?? '';
                $continuesCode = $current !== null && $line['cells']['units'] === ''
                    && (! preg_match('/[\d_]/u', $current['code']) || str_ends_with(trim($current['code']), '/'));
                // A subject prints one total. A line with its own code and total after a row that already has
                // its total is a new subject, whatever its code looks like (e.g. "Math Elective" / "3").
                $ownsTotal = $current !== null && $current['units'] !== null
                    && trim($line['cells']['code']) !== '' && $line['cells']['units'] !== '';
                if ($ownsTotal || (! $continuesCode && $this->startsCourse($line, $nextCode))) {
                    $this->finishRow($current, $subjects, $warnings);
                    $current = $this->newRow($electiveMode, $year, $semester, $group, $pageNumber, $layout);
                }
                if ($current !== null) {
                    $this->appendLine($current, $line['cells']);
                }
            }
            $this->finishRow($current, $subjects, $warnings);
        }

        foreach ($totals as $total) {
            $semesterRows = collect($subjects)
                ->where('entry_type', '!=', 'Elective option')
                ->where('year_level', $total['year_level'])
                ->where('semester', $total['semester']);
            // A printed subtotal may leave out units printed in parentheses, e.g. NSTP 1100 (3).
            $withoutParentheses = $semesterRows->whereNull('_units_in_parentheses')->sum('units');
            if (! in_array((float) $total['units'], [(float) $semesterRows->sum('units'), (float) $withoutParentheses], true)) {
                $warnings[] = [
                    'page' => $total['page'],
                    'message' => 'Extracted semester units do not match the printed subtotal. Check for missing rows.',
                ];
            }
        }
        $subjects = array_map(function (array $row) {
            unset($row['_units_in_parentheses']);

            return $row;
        }, $subjects);
        if ($subjects === []) {
            throw ValidationException::withMessages([
                'pdf' => 'No checklist rows were recognized. Select the Program of Study pages and use a PDF with selectable table text.',
            ]);
        }

        return [
            'subjects' => $subjects,
            'semester_totals' => $totals,
            'review_notes' => $warnings,
            'source_rows' => $sourceRows,
        ];
    }

    private function newRow(
        bool $electiveMode,
        ?int $year,
        ?int $semester,
        ?string $group,
        int $pageNumber,
        array $layout,
    ): array {
        return [
            '_no_lab_column' => $layout['laboratory'] === null,
            // The first unit value printed in parentheses, e.g. (3); removed before the rows are returned.
            '_units_in_parentheses' => null,
            'code' => '',
            'title' => '',
            'lecture_units' => $layout['lecture'] === null ? null : '',
            'laboratory_units' => $layout['laboratory'] === null ? '0' : '',
            'units' => null,
            'prerequisites' => $layout['prerequisite'] === null ? null : '',
            'year_level' => $electiveMode ? null : $year,
            'semester' => $electiveMode ? null : $semester,
            'entry_type' => $electiveMode ? 'Elective option' : 'Checklist course',
            'elective_group' => $electiveMode ? $group : null,
            'source_page' => $pageNumber,
        ];
    }

    private function fragments(Page $page): array
    {
        $fragments = [];
        foreach ($page->getDataTm() as $item) {
            $raw = str_replace(["\r", "\n", "\u{00A0}"], [' ', ' ', ' '], (string) ($item[1] ?? ''));
            $text = trim($raw);
            if ($raw === '') {
                continue;
            }
            $fragments[] = [
                'x' => (float) $item[0][4],
                'y' => (float) $item[0][5],
                'raw' => $raw,
                'text' => $text,
            ];
        }

        return $fragments;
    }

    private function lines(Page $page, array $layout): array
    {
        $groups = [];
        foreach (collect($this->fragments($page))->sortByDesc('y') as $fragment) {
            if ($fragment['y'] < 65) {
                continue;
            }
            $groupIndex = array_search(
                true,
                array_map(fn ($group) => abs($group['y'] - $fragment['y']) <= 2.5, $groups),
                true,
            );
            if ($groupIndex === false) {
                $groups[] = ['y' => $fragment['y'], 'fragments' => [$fragment]];
            } else {
                $groups[$groupIndex]['fragments'][] = $fragment;
            }
        }
        usort($groups, fn ($left, $right) => $right['y'] <=> $left['y']);

        return array_map(function ($group) use ($layout) {
            usort($group['fragments'], fn ($left, $right) => $left['x'] <=> $right['x']);
            $parts = [
                'code' => [], 'title' => [], 'lecture_units' => [], 'laboratory_units' => [],
                'units' => [], 'prerequisites' => [],
            ];
            $previous = null;
            $previousField = null;
            foreach ($group['fragments'] as $fragment) {
                $field = $this->fieldForX($fragment['x'], $layout);
                // PDF writers can emit adjacent digits separately (for example, subtotal 21).
                if ($previous !== null && ctype_digit($previous['raw']) && ctype_digit($fragment['raw'])
                    && $fragment['x'] - $previous['x'] <= 8 && abs($fragment['y'] - $previous['y']) < 1) {
                    $field = $previousField;
                }
                $parts[$field][] = $fragment['raw'];
                $previous = $fragment;
                $previousField = $field;
            }
            $cells = array_map(fn ($items) => trim(implode('', $items)), $parts);
            $text = trim(implode(' ', array_filter($cells, fn ($value) => $value !== '')));

            return ['y' => $group['y'], 'cells' => $cells, 'text' => $text];
        }, $groups);
    }

    private function fieldForX(float $x, array $layout): string
    {
        if ($x < $layout['codeTitleBoundary']) {
            return 'code';
        }
        if ($x < $layout['titleEnd']) {
            return 'title';
        }
        if ($layout['lecture'] !== null && $layout['laboratory'] !== null) {
            if ($x < ($layout['lecture'] + $layout['laboratory']) / 2) {
                return 'lecture_units';
            }
            if ($x < ($layout['laboratory'] + $layout['units']) / 2) {
                return 'laboratory_units';
            }
        }
        if ($x < $layout['prerequisiteStart']) {
            return 'units';
        }

        return 'prerequisites';
    }

    private function startsCourse(array $line, string $nextCode): bool
    {
        $code = trim($line['cells']['code']);
        if ($code === ''
            || preg_match('/^(catalog(?:ue)?|course|subject|total)$/iu', $code)
            || preg_match('/^\d+(?:\.\d+)+\.?\s*[A-Za-z]/u', $code)) {
            return false;
        }
        if (preg_match('/[A-Za-z]/u', $code) && preg_match('/[\d_]/u', $code)) {
            return true;
        }
        if (preg_match('/^_+$/u', $code) && $line['cells']['units'] !== '') {
            return true;
        }

        // A code prefix whose number wraps to the next line. OCR text layers can turn a capital I or L
        // into a lowercase letter (SOCSCi, SOCSCl), so after two capitals lowercase letters are allowed.
        return preg_match('/^(?:[A-Z][A-Z .-]{1,20}|[A-Z]{2}[A-Za-z .-]{0,19})$/u', $code)
            && ($line['cells']['units'] !== '' || preg_match('/^\d+[A-Za-z0-9_.-]*$/u', trim($nextCode)));
    }

    private function startsDelayedCodeRow(array $line): bool
    {
        return trim($line['cells']['code']) === ''
            && trim($line['cells']['title']) !== ''
            && collect(['lecture_units', 'laboratory_units', 'units'])
                ->contains(fn ($field) => trim($line['cells'][$field]) !== '');
    }

    private function appendLine(array &$row, array $cells): void
    {
        foreach (['code', 'title', 'prerequisites'] as $field) {
            if ($cells[$field] !== '') {
                $row[$field] = $this->append($row[$field], $cells[$field]);
            }
        }
        foreach (['lecture_units', 'laboratory_units'] as $field) {
            if ($cells[$field] !== '') {
                $row[$field] = $this->append($row[$field], $this->unwrapParentheses($row, $cells[$field]));
            }
        }
        if ($cells['units'] !== '') {
            $row['units'] = $this->number($this->unwrapParentheses($row, $cells['units']));
        }
    }

    /** Returns 3 for units printed as (3) and records the printed notation on the row. */
    private function unwrapParentheses(array &$row, string $value): string
    {
        if (! preg_match('/^\((\d+(?:\.\d+)?)\)$/', trim($value), $match)) {
            return $value;
        }
        $row['_units_in_parentheses'] ??= trim($value);

        return $match[1];
    }

    private function finishRow(?array &$row, array &$subjects, array &$warnings): void
    {
        if ($row === null) {
            return;
        }
        if ($row['_no_lab_column'] && $row['units'] !== null) {
            $row['lecture_units'] = (string) $row['units'];
            $row['laboratory_units'] = '0';
        }
        unset($row['_no_lab_column']);
        $this->fillEmptyUnitCell($row);
        $row['code'] = preg_replace('/^([A-Za-z]+)(?=[\d_])/u', '$1 ', trim($row['code']));
        $row['title'] = trim($row['title']);
        if ($row['prerequisites'] !== null) {
            $row['prerequisites'] = preg_replace('/\b([A-Za-z]{2,})(?=\d)/u', '$1 ', trim($row['prerequisites']));
        }
        if ((str_contains($row['code'], '_') && ! preg_match('/^MAJOR\b/iu', $row['title'])) || preg_match('/^\(?[\w ]*Elective\s+\d+\)?$/iu', $row['title'])) {
            $row['entry_type'] = 'Elective slot';
        }
        if ($row['units'] === null || ($row['entry_type'] !== 'Elective option'
            && ($row['year_level'] === null || $row['semester'] === null))) {
            $warnings[] = [
                'page' => $row['source_page'],
                'message' => $row['code'].': fill in missing units or year/semester before saving.',
            ];
        }
        if ($row['_units_in_parentheses'] !== null) {
            $warnings[] = [
                'page' => $row['source_page'],
                'message' => $row['code'].': the PDF prints units in parentheses, such as '.$row['_units_in_parentheses'].'. '
                    .'Parentheses usually mark non-credit units that the printed semester total leaves out. '
                    .'The number is captured; verify it before saving. The original notation is kept in the source rows.',
            ];
        }
        $lecture = $this->number($row['lecture_units']);
        $laboratory = $this->number($row['laboratory_units']);
        if ($lecture !== null && $laboratory !== null && $lecture + $laboratory !== $row['units']) {
            $warnings[] = [
                'page' => $row['source_page'],
                'message' => $row['code'].': lecture plus laboratory units differ from the printed total. Printed values retained.',
            ];
        }
        if (count($subjects) >= 500) {
            throw ValidationException::withMessages([
                'pdf' => 'The selected section contains more than 500 rows. Select only the Program of Study pages.',
            ]);
        }
        $subjects[] = $row;
        $row = null;
    }

    /**
     * A laboratory-only (or lecture-only) subject may print its empty unit cell as blank or a dash.
     * That cell becomes 0 only when the other cell equals the printed total; otherwise it stays for review.
     * The source rows keep the original cells.
     */
    private function fillEmptyUnitCell(array &$row): void
    {
        if ($row['units'] === null) {
            return;
        }
        foreach (['lecture_units' => 'laboratory_units', 'laboratory_units' => 'lecture_units'] as $empty => $other) {
            if ($row[$empty] !== null && preg_match('/^[-–—]?$/u', trim($row[$empty]))
                && $this->number($row[$other]) === $row['units']) {
                $row[$empty] = '0';

                return;
            }
        }
    }

    private function append(?string $current, string $next): string
    {
        return $current === null || $current === '' ? trim($next) : trim($current).' '.trim($next);
    }

    private function isHeader(string $text): bool
    {
        return preg_match('/^(catalog(?:ue)?|course|subject)\b.*(no\.?|number|code)/iu', $text)
            || preg_match('/^(catalog(?:ue)?|No\.|Descriptive|Title|Lec\b|Lab\b|Total\s+Units\b|Units\b|Prereq)/iu', $text)
            || preg_match('/^(descriptive )?title\b.*(units?|credits?|prerequisite)/iu', $text)
            || preg_match('/^(lec(?:ture)?\.?\s+lab(?:oratory)?\.?)$/iu', $text);
    }

    private function isElectiveGroup(array $line): bool
    {
        $text = $line['text'];

        return $line['cells']['units'] === ''
            && ! preg_match('/\d/u', $text)
            && mb_strlen($text) > 10
            && mb_strtoupper($text) === $text;
    }

    private function isTotalLine(array $line): bool
    {
        // A printed subtotal label can be extracted without its number, or with
        // the number in another column. It is still not a checklist subject.
        $label = '/^(?:(?:sub|grand|semester)\s*)?total(?:\s+(?:units|credits))?\s*:?\s*$/iu';
        if (preg_match($label, trim($line['cells']['code'] ?? ''))
            || (trim($line['cells']['code'] ?? '') === ''
                && preg_match($label, trim($line['cells']['title'] ?? '')))) {
            return true;
        }

        // A subtotal never prints a subject code, and its label may land in a unit column. A line with a code is a
        // subject even when its title says "Total" (e.g. "HM 3120 Operations Management and Total Quality Management").
        $title = trim($line['cells']['title'] ?? '');

        return trim($line['cells']['code'] ?? '') === ''
            && ($title === '' || preg_match('/^(?:(?:sub|grand|semester)\s*)?total\b/iu', $title))
            && preg_match('/\btotal\b/iu', $line['text'])
            && $this->number($line['cells']['units']) !== null;
    }

    private function placement(string $value, string $kind): ?int
    {
        if ($kind === 'semester' && preg_match('/^\s*(?:term\/)?(summer|mid\s*year|mid-year)\b/iu', $value)) {
            return 3;
        }
        if (! preg_match('/^\s*(first|second|third|fourth|fifth|sixth|[1-6](?:st|nd|rd|th)?)\s+'.preg_quote($kind, '/').'/iu', $value, $match)
            && ! preg_match('/^\s*'.preg_quote($kind, '/').'\s+([1-6])\b/iu', $value, $match)) {
            return null;
        }
        $ordinal = mb_strtolower($match[1]);

        return self::ORDINALS[$ordinal] ?? (int) $ordinal[0];
    }

    private function number(?string $value): int|float|null
    {
        if ($value === null || ! preg_match('/^(?:\d+(?:\.\d+)?|\[\d+(?:\.\d+)?\]|\(\d+(?:\.\d+)?\))$/', trim($value))) {
            return null;
        }

        $value = trim(trim($value), '[]()');

        return str_contains($value, '.') ? (float) $value : (int) $value;
    }
}
