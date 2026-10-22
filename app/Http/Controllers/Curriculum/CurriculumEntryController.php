<?php

namespace App\Http\Controllers\Curriculum;

use App\Factories\Curriculum\CurriculumPageFactory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Curriculum\CurriculumEntryRequest;
use App\Http\Requests\Curriculum\CurriculumImportRequest;
use App\Http\Requests\Curriculum\CurriculumMajorsRequest;
use App\Http\Resources\Curriculum\CurriculumResponse;
use App\Services\Curriculum\Import\CurriculumEntryService;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class CurriculumEntryController extends Controller
{
    public function create(Request $request, CurriculumPageFactory $pages): View
    {
        return view('index', $pages->manual(hash('sha256', $request->session()->getId()))->viewData());
    }

    public function import(CurriculumPageFactory $pages): View
    {
        return view('index', $pages->pdf()->viewData());
    }

    public function majors(CurriculumMajorsRequest $request, ProgramManifest $manifest): CurriculumResponse
    {
        return new CurriculumResponse($manifest->entryOptions($request->validated('program')));
    }

    public function extract(CurriculumEntryRequest $request, CurriculumEntryService $entries): CurriculumResponse
    {
        return new CurriculumResponse(
            $entries->extract($request->extraction()),
            'Review the extracted checklist before saving.',
        );
    }

    public function storeManual(CurriculumEntryRequest $request, CurriculumEntryService $entries): CurriculumResponse
    {
        $id = $entries->saveManual($request->submission(), $request->user(), $request->validated('workingDraftId'));
        return $this->saved($id);
    }

    public function storeImport(CurriculumImportRequest $request, CurriculumEntryService $entries): CurriculumResponse
    {
        return $this->saved($entries->saveImport($request->submission(), $request->boolean('unfinished')));
    }

    private function saved(string $id): CurriculumResponse
    {
        session()->flash('curriculum-imported', 'Draft proposal saved. Submit it when ready for OLOI review.');

        return new CurriculumResponse(
            ['id' => $id, 'redirect' => url('/').'?curriculum='.rawurlencode($id)],
            'Draft proposal saved.',
        );
    }
}
