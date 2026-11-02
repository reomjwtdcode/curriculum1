<?php

namespace App\Http\Controllers\Curriculum\Shared;

use App\Factories\Curriculum\PageFactory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Curriculum\RevisionRequest;
use App\Http\Resources\Curriculum\ModuleResponse;
use App\Services\Curriculum\Revision\RevisionService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RevisionController extends Controller
{
    public function edit(Request $request, string $curriculum, PageFactory $pages, RevisionService $revisions): View|RedirectResponse
    {
        $record = $revisions->editingRecord($request->user(), $curriculum);
        if ($record['id'] !== $curriculum) {
            return redirect()->route('curricula.edit', $record['id']);
        }
        return view('index', $pages->revision($curriculum, hash('sha256', $request->session()->getId()))->viewData());
    }

    public function revise(RevisionRequest $request, string $curriculum, RevisionService $revisions): ModuleResponse
    {
        Gate::authorize('edit-curriculum', [$revisions->find($curriculum)->source_record]);
        $unfinished = $request->boolean('unfinished');
        $id = $revisions->save($curriculum, $request->submission(), $unfinished, $request->validated('expectedRevision'));
        session()->flash('curriculum-imported', $unfinished ? 'Unfinished proposal saved.' : 'Draft proposal saved. Submit it when ready for OLOI review.');
        return new ModuleResponse([
            'id' => $id, 'redirect' => $unfinished ? route('curricula.edit', $id) : route('curricula.index', ['curriculum' => $id, 'scope' => 'all']),
        ], 'Draft proposal saved.');
    }
}
