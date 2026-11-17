<?php

namespace App\Http\Controllers\Curriculum\Oloi;

use App\Factories\Curriculum\PageFactory;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** OLOI's review queue: the curricula waiting for approval. */
class ApprovalQueueController extends Controller
{
    /** Lists submitted curricula (and other statuses through the filters) for OLOI to review. */
    public function index(Request $request, PageFactory $pages): View
    {
        return view('index', $pages->approvals($request->user(), $request->query())->viewData());
    }
}
