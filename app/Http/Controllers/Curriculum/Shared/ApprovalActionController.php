<?php

namespace App\Http\Controllers\Curriculum\Shared;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Curriculum\RespondsAfterSaving;
use App\Http\Requests\Curriculum\ApprovalRequest;
use App\Services\Curriculum\Approval\ApprovalService;
use Illuminate\Http\RedirectResponse;

/** The approval buttons: a Chair submits; OLOI approves (alone or with CHED) or returns with a reason. */
class ApprovalActionController extends Controller
{
    use RespondsAfterSaving;

    /** Moves a curriculum to its next approval status (submit, or one of ApprovalService::DECISIONS). */
    public function store(ApprovalRequest $request, string $curriculum, ApprovalService $approval): RedirectResponse
    {
        $input = $request->validated();
        $approval->transition($request->user(), $curriculum, $input['action'], $input['remarks'] ?? null, $input['ched_noted_on'] ?? null);

        return $this->savedRedirect($this->curriculumUrl($curriculum), 'Curriculum approval status updated.');
    }
}
