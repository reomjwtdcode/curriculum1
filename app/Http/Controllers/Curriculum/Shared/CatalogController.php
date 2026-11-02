<?php

namespace App\Http\Controllers\Curriculum\Shared;

use App\Factories\Curriculum\PageFactory;
use App\Http\Controllers\Controller;
use App\Http\Resources\Curriculum\ModuleResponse;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function index(Request $request, PageFactory $pages): View|ModuleResponse
    {
        $page = $pages->catalog($request->query(), $request->expectsJson());
        if ($request->expectsJson()) {
            return new ModuleResponse([
                'html' => view($page->screen, $page->values)->render(), 'state' => $page->state,
            ]);
        }

        return view('index', $page->viewData());
    }
}
