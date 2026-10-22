<?php

namespace App\Http\Controllers\Curriculum;

use App\Factories\Curriculum\CurriculumPageFactory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Curriculum\CurriculumRevisionRequest;
use App\Http\Resources\Curriculum\CurriculumResponse;
use App\Services\Curriculum\Revision\CurriculumRevisionService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CurriculumRevisionController extends Controller
{
    public function edit(Request $request, string $curriculum, CurriculumPageFactory $pages, CurriculumRevisionService $revisions): View|RedirectResponse
    {
        $record = $revisions->editingRecord($request->user(), $curriculum);
        if ($record['id'] !== $curriculum) {
            return redirect()->route('curricula.edit', $record['id']);
        }
        return view('index', $pages->revision($curriculum, hash('sha256', $request->session()->getId()))->viewData());
    }

    public function revise(CurriculumRevisionRequest $request, string $curriculum, CurriculumRevisionService $revisions): CurriculumResponse
    {
        Gate::authorize('edit-curriculum', [$revisions->find($curriculum)->source_record]);
        $unfinished = $request->boolean('unfinished');
        $id = $revisions->save($curriculum, $request->submission(), $unfinished, $request->validated('expectedRevision'));
        session()->flash('curriculum-imported', $unfinished ? 'Unfinished proposal saved.' : 'Draft proposal saved. Submit it when ready for OLOI review.');
        return new CurriculumResponse([
            'id' => $id, 'redirect' => $unfinished ? route('curricula.edit', $id) : route('curricula.index', ['curriculum' => $id, 'scope' => 'all']),
        ], 'Draft proposal saved.');
    }
}
