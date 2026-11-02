<?php

namespace App\Http\Controllers\Curriculum\Shared;

use App\Factories\Curriculum\PageFactory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Curriculum\DraftRequest;
use App\Http\Resources\Curriculum\ModuleResponse;
use App\Services\Curriculum\Draft\WorkingDraftStore;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DraftController extends Controller
{
    public function index(Request $request, PageFactory $pages): View
    {
        return view('index', $pages->workingDrafts($request->user())->viewData());
    }

    public function store(DraftRequest $request, WorkingDraftStore $store): ModuleResponse
    {
        $id = $store->save($request->user(), $request->submission());

        return new ModuleResponse(['id' => $id], 'Unfinished draft saved.');
    }

    public function edit(Request $request, string $draft, PageFactory $pages, WorkingDraftStore $store): View
    {
        $saved = $store->findForEditing($request->user(), $draft);
        $page = $pages->manual(hash('sha256', $request->session()->getId()));

        return view('index', [...$page->viewData(), 'workingDraft' => $saved]);
    }
}
