<?php

namespace App\Http\Controllers\Curriculum\Shared;

use App\Data\Curriculum\ProgramSubmission;
use App\Factories\Curriculum\ProgramPageFactory;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Curriculum\RespondsAfterSaving;
use App\Http\Requests\Curriculum\ProgramDepartmentRequest;
use App\Http\Requests\Curriculum\ProgramRequest;
use App\Http\Requests\Curriculum\ProgramTransitionRequest;
use App\Services\Curriculum\Reference\ProgramRequestService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProgramController extends Controller
{
    use RespondsAfterSaving;

    /** The list of program requests the user may see. */
    public function index(Request $request, ProgramPageFactory $pages): View
    {
        return view('index', $pages->listing($request->user())->viewData());
    }

    /** One program request (or an empty form for a new one). */
    public function show(Request $request, ProgramPageFactory $pages, ?string $program = null): View
    {
        return view('index', $pages->form($request->user(), $program)->viewData());
    }

    /** A Chair saves a new or edited program request as a draft. */
    public function save(ProgramRequest $request, ProgramRequestService $programs, ?string $program = null): RedirectResponse
    {
        $saved = $programs->save($request->user(), ProgramSubmission::fromValidated($request->validated()), $program);

        return $this->savedRedirect(route('curricula.programs.show', $saved->id), 'Program draft saved.');
    }

    /** Submit (Chair), approve or return (OLOI) a program request. */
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

        return $this->savedRedirect(route('curricula.programs.show', $program), 'Program status updated.');
    }

    /** Admin sets the department that owns a program request. */
    public function department(ProgramDepartmentRequest $request, string $program, ProgramRequestService $programs): RedirectResponse
    {
        $programs->setDepartment($request->user(), $program, $request->validated('department'));

        return $this->savedRedirect(route('curricula.programs.show', $program), 'Owning department saved.');
    }
}
