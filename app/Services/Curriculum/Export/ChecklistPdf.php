<?php

namespace App\Services\Curriculum\Export;

use App\Data\Curriculum\PdfDocument;
use App\Services\Curriculum\Catalog\CatalogExplorer;
use App\Services\Curriculum\Catalog\CatalogRepository;
use App\Services\Curriculum\Validation\CurriculumMap;
use App\Services\Curriculum\Validation\ProgramOutcomes;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ChecklistPdf
{
    public function __construct(
        private readonly CatalogRepository $catalog,
        private readonly CatalogExplorer $explorer,
    ) {
    }

    public function make(string $id): PdfDocument
    {
        $catalog = $this->catalog->load();
        abort_if($catalog['status'] === 'unavailable', 503, 'The curriculum catalog is unavailable. Try again later.');
        $record = collect($catalog['curricula'])->firstWhere('id', $id);
        abort_unless($record, 404);
        Gate::authorize('download-curriculum', [$record]);

        $catalog = $this->explorer->decorate($catalog);
        $record = collect($catalog['curricula'])->firstWhere('id', $id);
        $values = $this->explorer->groupChecklist($catalog['subjects'], $id);
        $options = new Options([
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
            'chroot' => public_path('images'),
            'defaultFont' => 'DejaVu Sans',
            'fontCache' => storage_path('framework/cache'),
            'tempDir' => storage_path('framework/cache'),
        ]);
        $pdf = new Dompdf($options);
        $pdf->setPaper('A4');
        $frame = app(PdfPageFrame::class);
        $footerLines = $frame->footerLines($pdf, $record);
        $pdf->loadHtml(view('curriculum.shared.catalog.pdf', [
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

        $name = Str::slug($record['base_program_name'] ?? $record['program_name']);

        return new PdfDocument($pdf->output(), substr($name, 0, 100).'-v'.$record['version'].'-checklist.pdf');
    }
}
