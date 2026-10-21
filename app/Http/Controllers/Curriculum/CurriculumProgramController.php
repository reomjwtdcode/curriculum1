<?php

namespace App\Http\Controllers\Curriculum;

use App\Data\Curriculum\ProgramSubmission;
use App\Factories\Curriculum\ProgramPageFactory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Curriculum\ProgramRequest;
use App\Services\Curriculum\Reference\ProgramRequestService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CurriculumProgramController extends Controller
{
    public function index(Request $request, ProgramPageFactory $pages)
    {
        return view('index', $pages->listing($request->user())->viewData());
    }

    public function show(Request $request, ProgramPageFactory $pages, ?string $program = null)
    {
        return view('index', $pages->form($request->user(), $program)->viewData());
    }

    public function save(ProgramRequest $request, ProgramRequestService $programs, ?string $program = null)
    {
        $saved = $programs->save($request->user(), ProgramSubmission::fromValidated($request->validated()), $program);

        return redirect()->route('curricula.programs.show', $saved->id)->with('program-message', 'Program draft saved.');
    }

    public function transition(Request $request, string $program, ProgramRequestService $programs)
    {
        $input = $request->validate([
            'action' => ['required', Rule::in(['submit', 'approve', 'return'])],
            'revision' => ['required', 'integer', 'min:1'], 'confirmed' => ['accepted'],
            'remarks' => ['nullable', 'string', 'max:2000', 'required_if:action,return'],
            'course_id' => ['nullable', 'integer', 'min:1'],
            'major_id' => ['prohibited'],
            'major_mappings' => ['sometimes', 'array', 'max:50'],
            'major_mappings.*' => ['nullable', 'integer', 'min:1'],
        ]);
        $programs->transition(
            $request->user(),
            $program,
            $input['action'],
            (int) $input['revision'],
            $input['remarks'] ?? null,
            isset($input['course_id']) ? (int) $input['course_id'] : null,
            $input['major_mappings'] ?? [],
        );

        return redirect()->route('curricula.programs.show', $program)->with('program-message', 'Program status updated.');
    }
}
