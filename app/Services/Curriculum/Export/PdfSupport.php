<?php

namespace App\Services\Curriculum\Export;

use App\Services\Curriculum\Catalog\CatalogExplorer;
use App\Services\Curriculum\Catalog\CatalogRepository;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/** Shared by the Program of Study and OAD Checklist PDFs: record lookup, Dompdf setup, filenames. */
class PdfSupport
{
    public function __construct(
        private readonly CatalogRepository $catalog,
        private readonly CatalogExplorer $explorer,
    ) {
    }

    /**
     * The decorated catalog and the downloadable record, checked with the given Gate (for example
     * download-curriculum, or download-ched-submission for a record Waiting for CHED).
     * 503 when the catalog is unavailable, 404 when unknown or not visible, 403 when not downloadable.
     *
     * @return array{catalog: array, record: array}
     */
    public function record(string $id, string $ability): array
    {
        // Only this curriculum's series: a PDF never needs the rest of the catalog (cleanup Step 5e).
        $catalog = $this->catalog->loadSeriesOf($id);
        abort_if($catalog['status'] === 'unavailable', 503, 'The curriculum catalog is unavailable. Try again later.');
        $record = collect($catalog['curricula'])->firstWhere('id', $id);
        abort_unless($record, 404);
        Gate::authorize($ability, [$record]);
        $catalog = $this->explorer->decorate($catalog);

        return ['catalog' => $catalog, 'record' => collect($catalog['curricula'])->firstWhere('id', $id)];
    }

    /** A Dompdf instance with the module's safe settings (no remote files, no PHP, no JavaScript), A4. */
    public function dompdf(): Dompdf
    {
        $pdf = new Dompdf(new Options([
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
            'chroot' => [public_path('images'), public_path('fonts')],
            'defaultFont' => 'DejaVu Sans',
            // Registered fonts (Arimo for the OAD Checklist) are copied here, not into vendor/.
            'fontDir' => storage_path('fonts'),
            'fontCache' => storage_path('framework/cache'),
            'tempDir' => storage_path('framework/cache'),
        ]));
        $pdf->setPaper('A4');

        return $pdf;
    }

    /** One scheme for the PDFs of an official version: {program-slug}-v{version}-{kind}.pdf */
    public function filename(array $record, string $kind): string
    {
        return $this->slug($record).'-v'.$record['version'].'-'.$kind.'.pdf';
    }

    /** For a curriculum that has no version number yet (Waiting for CHED): {program-slug}-{kind}.pdf */
    public function unversionedFilename(array $record, string $kind): string
    {
        return $this->slug($record).'-'.$kind.'.pdf';
    }

    private function slug(array $record): string
    {
        return substr(Str::slug($record['base_program_name'] ?? $record['program_name']), 0, 100);
    }
}
