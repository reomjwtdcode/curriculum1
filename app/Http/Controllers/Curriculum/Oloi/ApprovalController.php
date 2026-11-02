<?php

namespace App\Http\Controllers\Curriculum\Oloi;

use App\Factories\Curriculum\PageFactory;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ApprovalController extends Controller
{
    public function index(Request $request, PageFactory $pages): View
    {
        return view('index', $pages->approvals($request->user(), $request->query())->viewData());
    }
}
