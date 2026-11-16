<?php

namespace App\Http\Controllers\Curriculum\Shared;

use App\Data\Curriculum\ProgramSubmission;
use App\Factories\Curriculum\ProgramPageFactory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Curriculum\ProgramRequest;
use App\Http\Requests\Curriculum\ProgramTransitionRequest;
use App\Services\Curriculum\Reference\ProgramRequestService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProgramController extends Controller
{
    public function index(Request $request, ProgramPageFactory $pages): View
    {
        return view('index', $pages->listing($request->user())->viewData());
    }

    public function show(Request $request, ProgramPageFactory $pages, ?string $program = null): View
    {
        return view('index', $pages->form($request->user(), $program)->viewData());
    }

    public function save(ProgramRequest $request, ProgramRequestService $programs, ?string $program = null): RedirectResponse
    {
        $saved = $programs->save($request->user(), ProgramSubmission::fromValidated($request->validated()), $program);

        return redirect()->route('curricula.programs.show', $saved->id)->with('curriculum-success', 'Program draft saved.');
    }

    public function transition(ProgramTransitionRequest $request, string $program, ProgramRequestService $programs): RedirectResponse
    {
        $input = $request->validated();
        $programs->transition(
            $request->user(),
            $program,
            $input['action'],
            (int) $input['revision'],
            $input['remarks'] ?? null,
            isset($input['course_id']) ? (int) $input['course_id'] : null,
            $input['major_mappings'] ?? [],
        );

        return redirect()->route('curricula.programs.show', $program)->with('curriculum-success', 'Program status updated.');
    }
}
