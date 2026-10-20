<?php

namespace App\Http\Controllers\Curriculum;

use App\Http\Controllers\Controller;
use App\Services\Curriculum\Approval\CurriculumApprovalService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CurriculumApprovalController extends Controller
{
    public function status(Request $request, \App\Factories\Curriculum\CurriculumPageFactory $pages)
    {
        return view('index', $pages->approvalStatus($request->user())->viewData());
    }

    public function index(\App\Factories\Curriculum\CurriculumPageFactory $pages)
    {
        return view('index', $pages->approvals()->viewData());
    }

    public function store(Request $request, string $curriculum, CurriculumApprovalService $approval)
    {
        $input = $request->validate([
            'action' => ['required', Rule::in(['submit', 'approve', 'return'])],
            'remarks' => ['nullable', 'string', 'max:2000', 'required_if:action,return'],
        ]);
        $approval->transition($request->user(), $curriculum, $input['action'], $input['remarks'] ?? null);

        return redirect()->route('curricula.index', ['curriculum' => $curriculum])
            ->with('curriculum-imported', 'Curriculum approval status updated.');
    }
}
