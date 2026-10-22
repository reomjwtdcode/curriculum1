<?php

namespace App\Http\Controllers\Curriculum;

use App\Factories\Curriculum\CurriculumPageFactory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Curriculum\CurriculumDraftRequest;
use App\Http\Resources\Curriculum\CurriculumResponse;
use App\Services\Curriculum\Draft\CurriculumWorkingDraftStore;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class CurriculumDraftController extends Controller
{
    public function index(Request $request, CurriculumPageFactory $pages): View
    {
        return view('index', $pages->workingDrafts($request->user())->viewData());
    }

    public function store(CurriculumDraftRequest $request, CurriculumWorkingDraftStore $store): CurriculumResponse
    {
        $id = $store->save($request->user(), $request->submission());

        return new CurriculumResponse(['id' => $id], 'Unfinished draft saved.');
    }

    public function edit(Request $request, string $draft, CurriculumPageFactory $pages, CurriculumWorkingDraftStore $store): View
    {
        $saved = $store->findForEditing($request->user(), $draft);
        $page = $pages->manual(hash('sha256', $request->session()->getId()));

        return view('index', [...$page->viewData(), 'workingDraft' => $saved]);
    }
}
