<?php

namespace App\Factories\Curriculum;

use App\Data\Curriculum\PageData;
use App\Models\Cais\Program;
use App\Models\Curriculum\RequestedProgram;
use App\Models\User;
use App\Services\Curriculum\Approval\ApprovalStatus;
use App\Services\Curriculum\Reference\ProgramManifest;
use App\Services\Curriculum\Reference\ProgramMappings;
use App\Services\Curriculum\Reference\ProgramRequestService;

class ProgramPageFactory
{
    public function __construct(private readonly ProgramRequestService $programs, private readonly ProgramManifest $manifest)
    {
    }

    public function listing(User $actor): PageData
    {
        $query = RequestedProgram::query()->with(['author', 'majors'])->latest('updated_at');
        if (! $actor->hasPermissionTo('curricula.view-all')) {
            if ($actor->hasPermissionTo('curricula.view-assigned')) {
                $query->whereIn('college_key', $this->programs->colleges($actor));
            } else {
                $query->approved();
            }
        }

        return new PageData('curriculum.shared.programs.index', [
            'programRequests' => $query->paginate(15),
            'colleges' => collect($this->manifest->reference()['colleges'])->keyBy('id'),
        ]);
    }

    public function form(User $actor, ?string $id): PageData
    {
        $program = $id ? RequestedProgram::with(['author', 'majors'])->findOrFail($id) : null;
        if ($program) {
            abort_unless($this->programs->canView($actor, $program), 403);
        } else {
            abort_unless($actor->hasPermissionTo('curricula.create'), 403);
        }
        $colleges = collect($this->manifest->reference()['colleges']);
        $choices = $colleges->whereIn('id', $this->programs->colleges($actor))->values()->all();
        $courses = collect();
        if ($program?->status === ApprovalStatus::SUBMITTED && $actor->hasPermissionTo('curricula.approve')) {
            $collegeId = app(ProgramMappings::class)->college($program->college_key);
            if ($collegeId) {
                $courses = Program::with('majors')->where('college_id', $collegeId)
                    ->whereRaw('LOWER(TRIM(course_desc)) = ?', [mb_strtolower(trim($program->name))])
                    ->orderBy('course_desc')->get();
            }
        }

        return new PageData('curriculum.shared.programs.show', [
            'programRequest' => $program, 'colleges' => $colleges->keyBy('id'), 'collegeChoices' => $choices,
            'canEditProgram' => ! $program || $this->programs->canEdit($actor, $program), 'courses' => $courses,
        ]);
    }
}
