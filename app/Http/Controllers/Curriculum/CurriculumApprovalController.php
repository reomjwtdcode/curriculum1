<?php

namespace App\Http\Controllers\Curriculum;

use App\Factories\Curriculum\CurriculumPageFactory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Curriculum\CurriculumApprovalRequest;
use App\Services\Curriculum\Approval\CurriculumApprovalService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CurriculumApprovalController extends Controller
{
    public function status(Request $request, CurriculumPageFactory $pages): View
    {
        return view('index', $pages->approvalStatus($request->user(), $request->query())->viewData());
    }

    public function index(Request $request, CurriculumPageFactory $pages): View
    {
        return view('index', $pages->approvals($request->user(), $request->query())->viewData());
    }

    public function store(CurriculumApprovalRequest $request, string $curriculum, CurriculumApprovalService $approval): RedirectResponse
    {
        $input = $request->validated();
        $approval->transition($request->user(), $curriculum, $input['action'], $input['remarks'] ?? null);

        return redirect()->route('curricula.index', ['curriculum' => $curriculum])
            ->with('curriculum-imported', 'Curriculum approval status updated.');
    }
}
