<?php

namespace App\Http\Controllers\Curriculum;

use App\Factories\Curriculum\PageFactory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Curriculum\ApprovalRequest;
use App\Services\Curriculum\Approval\ApprovalService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ApprovalController extends Controller
{
    public function status(Request $request, PageFactory $pages): View
    {
        return view('index', $pages->approvalStatus($request->user(), $request->query())->viewData());
    }

    public function index(Request $request, PageFactory $pages): View
    {
        return view('index', $pages->approvals($request->user(), $request->query())->viewData());
    }

    public function store(ApprovalRequest $request, string $curriculum, ApprovalService $approval): RedirectResponse
    {
        $input = $request->validated();
        $approval->transition($request->user(), $curriculum, $input['action'], $input['remarks'] ?? null);

        return redirect()->route('curricula.index', ['curriculum' => $curriculum])
            ->with('curriculum-imported', 'Curriculum approval status updated.');
    }
}
