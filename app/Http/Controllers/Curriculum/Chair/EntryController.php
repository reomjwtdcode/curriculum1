<?php

namespace App\Http\Controllers\Curriculum\Chair;

use App\Factories\Curriculum\PageFactory;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Curriculum\RespondsAfterSaving;
use App\Http\Requests\Curriculum\EntryRequest;
use App\Http\Requests\Curriculum\ImportRequest;
use App\Http\Requests\Curriculum\MajorsRequest;
use App\Http\Resources\Curriculum\ModuleResponse;
use App\Services\Curriculum\Import\EntryService;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EntryController extends Controller
{
    use RespondsAfterSaving;

    /** Opens the manual-entry editor for a new curriculum. */
    public function create(Request $request, PageFactory $pages): View
    {
        return view('index', $pages->manual(hash('sha256', $request->session()->getId()))->viewData());
    }

    /** Opens the PDF import page. */
    public function import(PageFactory $pages): View
    {
        return view('index', $pages->pdf()->viewData());
    }

    /** The majors/tracks of the chosen program, for the editor's dropdown. */
    public function majors(MajorsRequest $request, ProgramManifest $manifest): ModuleResponse
    {
        return new ModuleResponse($manifest->entryOptions($request->validated('program')));
    }

    /** Reads an uploaded PDF and returns its rows for the Chair to review before saving. */
    public function extract(EntryRequest $request, EntryService $entries): ModuleResponse
    {
        return new ModuleResponse(
            $entries->extract($request->extraction()),
            'Review the extracted checklist before saving.',
        );
    }

    /** Saves a typed-in curriculum as a draft proposal, then opens it in the catalog. */
    public function storeManual(EntryRequest $request, EntryService $entries): ModuleResponse|RedirectResponse
    {
        $id = $entries->saveManual($request->submission(), $request->user(), $request->validated('workingDraftId'));

        return $this->savedDraft($request, $id);
    }

    /** Saves a reviewed PDF import as a draft proposal, then opens it in the catalog. */
    public function storeImport(ImportRequest $request, EntryService $entries): ModuleResponse|RedirectResponse
    {
        $id = $entries->saveImport($request->submission(), $request->boolean('unfinished'));

        return $this->savedDraft($request, $id);
    }

    private function savedDraft(Request $request, string $id): ModuleResponse|RedirectResponse
    {
        return $this->saved($request, $this->curriculumUrl($id), 'Draft proposal saved. Submit it when ready for OLOI review.', ['id' => $id]);
    }
}
