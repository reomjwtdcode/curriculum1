<?php

namespace App\Http\Controllers\Curriculum\Shared;

use App\Http\Controllers\Controller;
use App\Services\Curriculum\ChangeLog\ChangeLogSheet;
use App\Services\Curriculum\Export\ChangeLogPdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;

/** The change log (logsheet) of a curriculum: who changed what, and when, across all its versions. */
class ChangeLogController extends Controller
{
    /** The change log page of the curriculum's series. */
    public function index(string $curriculum, ChangeLogSheet $sheet): View
    {
        return view('index', [...$sheet->for($curriculum), 'screen' => 'curriculum.shared.change-log.index']);
    }

    /** The same change log as an A4 landscape PDF. */
    public function download(string $curriculum, ChangeLogPdf $pdf): Response
    {
        $document = $pdf->make($curriculum);

        return response($document->contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$document->filename.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
