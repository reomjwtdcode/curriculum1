<?php

namespace App\Http\Controllers\Curriculum;

use App\Http\Controllers\Controller;
use App\Factories\Curriculum\CurriculumPageFactory;
use App\Exceptions\CurriculumOperationFailed;
use App\Http\Requests\Curriculum\CurriculumEntryRequest;
use App\Http\Requests\Curriculum\CurriculumImportRequest;
use App\Http\Requests\Curriculum\CurriculumMajorsRequest;
use App\Http\Resources\Curriculum\CurriculumResponse;
use App\Services\Curriculum\Import\CurriculumEntryService;
use App\Services\Curriculum\Revision\CurriculumRemovalService;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;

class CurriculumController extends Controller
{
    public function edit(Request $request, string $curriculum, CurriculumPageFactory $pages): View|RedirectResponse
    {
        $record = app(\App\Services\Curriculum\Revision\CurriculumRevisionService::class)->find($curriculum)->source_record;
        \Illuminate\Support\Facades\Gate::authorize('edit-curriculum', [$record]);
        if (! ($record['is_proposal'] ?? false)) {
            $proposal = \App\Models\Cais\CurriculumProposal::open()->where('open_series_id', $record['series_id'] ?? $curriculum)->first();
            if ($proposal) {
                \Illuminate\Support\Facades\Gate::authorize('edit-curriculum', [$proposal->source_record]);
                return redirect()->route('curricula.edit', $proposal->record_id);
            }
        }
        return view('index', $pages->revision($curriculum, hash('sha256', $request->session()->getId()))->viewData());
    }

    public function revise(\App\Http\Requests\Curriculum\CurriculumRevisionRequest $request, string $curriculum, \App\Services\Curriculum\Revision\CurriculumRevisionService $revisions): CurriculumResponse
    {
        \Illuminate\Support\Facades\Gate::authorize('edit-curriculum', [$revisions->find($curriculum)->source_record]);
        $unfinished = $request->boolean('unfinished');
        $id = $revisions->save($curriculum, $request->submission(), $unfinished, $request->validated('expectedRevision'));
        session()->flash('curriculum-imported', $unfinished ? 'Unfinished proposal saved.' : 'Draft proposal saved. Submit it when ready for OLOI review.');
        return new CurriculumResponse([
            'id' => $id, 'redirect' => $unfinished ? route('curricula.edit', $id) : route('curricula.index', ['curriculum' => $id, 'scope' => 'all']),
        ], 'Draft proposal saved.');
    }

    public function destroy(Request $request, string $curriculum, CurriculumRemovalService $removal): CurriculumResponse|RedirectResponse
    {
        \Illuminate\Support\Facades\Gate::authorize('curricula.remove');
        abort_unless(config('curriculum.temporary_removal_enabled'), 403);
        try {
            $input = $request->validate([
                'scope' => ['sometimes', 'required', 'in:selected,all'],
                'versions' => ['required_if:scope,selected', 'array', 'min:1', 'max:500'],
                'versions.*' => ['required', 'string', 'distinct', 'regex:/\A(?:manual|import)-[a-f0-9]{64}\z/'],
            ]);
            $removal->remove($curriculum, $input['scope'] ?? 'selected', $input['versions'] ?? null);
        } catch (CurriculumOperationFailed $exception) {
            if ($request->expectsJson()) {
                throw $exception;
            }
            report($exception);

            return redirect()->to(route('curricula.index', [], false), 303)
                ->with('curriculum-removal-error', $exception->getMessage());
        }
        session()->flash('curriculum-imported', 'Curriculum removed from the catalog.');

        if (!$request->expectsJson()) {
            return redirect()->to(route('curricula.index', [], false), 303);
        }

        return new CurriculumResponse(['redirect' => url('/')], 'Curriculum removed from the catalog.');
    }

    public function index(Request $request, CurriculumPageFactory $pages): View|CurriculumResponse
    {
        $page = $pages->catalog($request->query(), $request->expectsJson());
        if ($request->expectsJson()) {
            return new CurriculumResponse([
                'html' => view($page->screen, $page->values)->render(), 'state' => $page->state,
            ]);
        }

        return view('index', $page->viewData());
    }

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
        $id = $entries->saveManual($request->submission());
        if ($request->validated('workingDraftId')) {
            \App\Models\CurriculumWorkingDraft::where('user_id', $request->user()->id)->whereKey($request->validated('workingDraftId'))->delete();
        }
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
