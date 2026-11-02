<?php

namespace App\Http\Controllers\Curriculum\Chair;

use App\Factories\Curriculum\PageFactory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Curriculum\EntryRequest;
use App\Http\Requests\Curriculum\ImportRequest;
use App\Http\Requests\Curriculum\MajorsRequest;
use App\Http\Resources\Curriculum\ModuleResponse;
use App\Services\Curriculum\Import\EntryService;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class EntryController extends Controller
{
    public function create(Request $request, PageFactory $pages): View
    {
        return view('index', $pages->manual(hash('sha256', $request->session()->getId()))->viewData());
    }

    public function import(PageFactory $pages): View
    {
        return view('index', $pages->pdf()->viewData());
    }

    public function majors(MajorsRequest $request, ProgramManifest $manifest): ModuleResponse
    {
        return new ModuleResponse($manifest->entryOptions($request->validated('program')));
    }

    public function extract(EntryRequest $request, EntryService $entries): ModuleResponse
    {
        return new ModuleResponse(
            $entries->extract($request->extraction()),
            'Review the extracted checklist before saving.',
        );
    }

    public function storeManual(EntryRequest $request, EntryService $entries): ModuleResponse
    {
        $id = $entries->saveManual($request->submission(), $request->user(), $request->validated('workingDraftId'));
        return $this->saved($id);
    }

    public function storeImport(ImportRequest $request, EntryService $entries): ModuleResponse
    {
        return $this->saved($entries->saveImport($request->submission(), $request->boolean('unfinished')));
    }

    private function saved(string $id): ModuleResponse
    {
        session()->flash('curriculum-imported', 'Draft proposal saved. Submit it when ready for OLOI review.');

        return new ModuleResponse(
            ['id' => $id, 'redirect' => url('/').'?curriculum='.rawurlencode($id)],
            'Draft proposal saved.',
        );
    }
}
