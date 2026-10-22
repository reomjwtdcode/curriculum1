<?php

namespace App\Http\Controllers\Curriculum;

use App\Factories\Curriculum\CurriculumPageFactory;
use App\Http\Controllers\Controller;
use App\Http\Resources\Curriculum\CurriculumResponse;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class CurriculumController extends Controller
{
    public function index(Request $request, CurriculumPageFactory $pages): View|CurriculumResponse
    {
        $page = $pages->catalog($request->query(), $request->expectsJson());
        if ($request->expectsJson()) {
            return new CurriculumResponse([
                'html' => view($page->screen, $page->values)->render(), 'state' => $page->state,
            ]);
        }

        return view('index', $page->viewData());
    }
}
