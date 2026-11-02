<?php

namespace App\Http\Controllers\Curriculum\Shared;

use App\Http\Controllers\Controller;
use App\Http\Requests\Curriculum\ApprovalRequest;
use App\Services\Curriculum\Approval\ApprovalService;
use Illuminate\Http\RedirectResponse;

class ApprovalController extends Controller
{
    public function store(ApprovalRequest $request, string $curriculum, ApprovalService $approval): RedirectResponse
    {
        $input = $request->validated();
        $approval->transition($request->user(), $curriculum, $input['action'], $input['remarks'] ?? null);

        return redirect()->route('curricula.index', ['curriculum' => $curriculum])
            ->with('curriculum-imported', 'Curriculum approval status updated.');
    }
}
