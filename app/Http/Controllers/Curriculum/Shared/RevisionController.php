<?php

namespace App\Http\Controllers\Curriculum\Shared;

use App\Factories\Curriculum\PageFactory;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Curriculum\RespondsAfterSaving;
use App\Http\Requests\Curriculum\RevisionRequest;
use App\Http\Resources\Curriculum\ModuleResponse;
use App\Services\Curriculum\Revision\RevisionService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RevisionController extends Controller
{
    use RespondsAfterSaving;

    /** Opens the editor for a curriculum, or for its series' open proposal if one exists. */
    public function edit(Request $request, string $curriculum, PageFactory $pages, RevisionService $revisions): View|RedirectResponse
    {
        $record = $revisions->editingRecord($request->user(), $curriculum);
        if ($record['id'] !== $curriculum) {
            return redirect()->route('curricula.edit', $record['id']);
        }
        return view('index', $pages->revision($curriculum, hash('sha256', $request->session()->getId()))->viewData());
    }

    /** Saves edits as a proposal in the same series. Unfinished work reopens the editor; otherwise the catalog. */
    public function revise(RevisionRequest $request, string $curriculum, RevisionService $revisions): ModuleResponse|RedirectResponse
    {
        // RevisionService::save() checks canEdit once, on the locked row.
        $unfinished = $request->boolean('unfinished');
        $id = $revisions->save($curriculum, $request->submission(), $unfinished, $request->validated('expectedRevision'));

        return $unfinished
            ? $this->saved($request, route('curricula.edit', $id), 'Unfinished proposal saved.', ['id' => $id])
            : $this->saved($request, $this->curriculumUrl($id), 'Draft proposal saved. Submit it when ready for OLOI review.', ['id' => $id]);
    }
}
