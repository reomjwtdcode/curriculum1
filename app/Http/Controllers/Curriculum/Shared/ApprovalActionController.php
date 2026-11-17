<?php

namespace App\Http\Controllers\Curriculum\Shared;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Curriculum\RespondsAfterSaving;
use App\Http\Requests\Curriculum\ApprovalRequest;
use App\Services\Curriculum\Approval\ApprovalService;
use Illuminate\Http\RedirectResponse;

/** The approval buttons: a Chair submits; OLOI approves or returns. */
class ApprovalActionController extends Controller
{
    use RespondsAfterSaving;

    /** Moves a curriculum to its next approval status (submit, approve or return). */
    public function store(ApprovalRequest $request, string $curriculum, ApprovalService $approval): RedirectResponse
    {
        $input = $request->validated();
        $approval->transition($request->user(), $curriculum, $input['action'], $input['remarks'] ?? null);

        return $this->savedRedirect($this->curriculumUrl($curriculum), 'Curriculum approval status updated.');
    }
}
