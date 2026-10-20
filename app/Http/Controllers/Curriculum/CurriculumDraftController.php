<?php

namespace App\Http\Controllers\Curriculum;

use App\Http\Controllers\Controller;
use App\Models\CurriculumWorkingDraft;
use App\Services\Curriculum\Access\CurriculumAccess;
use App\Factories\Curriculum\CurriculumPageFactory;
use App\Http\Resources\Curriculum\CurriculumResponse;
use Illuminate\Http\Request;

class CurriculumDraftController extends Controller
{
    public function index(Request $request, CurriculumPageFactory $pages)
    {
        return view('index', $pages->workingDrafts($request->user())->viewData());
    }

    public function store(\App\Http\Requests\Curriculum\CurriculumDraftRequest $request, \App\Services\Curriculum\Import\CurriculumWorkingDraftStore $store): CurriculumResponse
    {
        $id = $store->save($request->user(), $request->submission());

        return new CurriculumResponse(['id' => $id], 'Unfinished draft saved.');
    }
    public function edit(Request $request, string $draft, CurriculumPageFactory $pages, CurriculumAccess $access)
    {
        $saved = CurriculumWorkingDraft::where('user_id', $request->user()->id)->findOrFail($draft);
        abort_unless($access->canCreate($request->user(), $saved->program_key), 403);
        $page = $pages->manual(hash('sha256', $request->session()->getId()));

        return view('index', [...$page->viewData(), 'workingDraft' => $saved]);
    }
}
