<?php

namespace App\Http\Controllers\Curriculum\Chair;

use App\Factories\Curriculum\PageFactory;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ApprovalStatusController extends Controller
{
    /** The Chair's page that tracks their curricula through review. */
    public function index(Request $request, PageFactory $pages): View
    {
        return view('index', $pages->approvalStatus($request->user(), $request->query())->viewData());
    }
}
