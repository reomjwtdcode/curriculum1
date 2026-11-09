<?php

namespace App\Services\Curriculum\Export;

use App\Data\Curriculum\PdfDocument;
use App\Services\Curriculum\Catalog\CatalogExplorer;
use App\Services\Curriculum\Catalog\CatalogRepository;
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
        $pdf->loadHtml(view('curriculum.shared.catalog.pdf', [
            ...$values, 'record' => $record,
        ])->render());
        $pdf->render();
        $pdf->getCanvas()->page_text(42, 810, 'Program of Study | Page {PAGE_NUM} of {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('DejaVu Sans'), 8);

        $name = Str::slug($record['base_program_name'] ?? $record['program_name']);

        return new PdfDocument($pdf->output(), substr($name, 0, 100).'-v'.$record['version'].'-checklist.pdf');
    }
}
