<?php

namespace App\Http\Controllers\Curriculum\Shared;

use App\Data\Curriculum\PdfDocument;
use App\Factories\Curriculum\PageFactory;
use App\Http\Controllers\Controller;
use App\Http\Resources\Curriculum\ModuleResponse;
use App\Services\Curriculum\Export\OadChecklistPdf;
use App\Services\Curriculum\Export\ProgramOfStudyPdf;
use App\Services\Curriculum\Export\ProgramOfStudyVersion;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CatalogController extends Controller
{
    /** Program of Study PDF of an approved curriculum (the Final Version). */
    public function downloadProgramOfStudy(string $curriculum, ProgramOfStudyPdf $pdf): Response
    {
        return $this->attachment($pdf->make($curriculum));
    }

    /** Program of Study PDF sent to CHED (the Contents Noted checklist), while the curriculum is Waiting for CHED. */
    public function downloadChedSubmission(string $curriculum, ProgramOfStudyPdf $pdf): Response
    {
        return $this->attachment($pdf->make($curriculum, ProgramOfStudyVersion::ChedSubmission));
    }

    /** OAD (Office of Admissions) Checklist PDF of an approved curriculum. */
    public function downloadOadChecklist(string $curriculum, OadChecklistPdf $pdf): Response
    {
        return $this->attachment($pdf->make($curriculum));
    }

    /** The catalog page; when the page's JavaScript asks (JSON), only the updated HTML and filter state. */
    public function index(Request $request, PageFactory $pages): View|ModuleResponse
    {
        $page = $pages->catalog($request->query(), $request->expectsJson());
        if ($request->expectsJson()) {
            return new ModuleResponse([
                'html' => view($page->screen, $page->values)->render(), 'state' => $page->state,
            ]);
        }

        return view('index', $page->viewData());
    }

    private function attachment(PdfDocument $document): Response
    {
        return response($document->contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$document->filename.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
