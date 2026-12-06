<?php

namespace App\Http\Controllers\Curriculum\SuperAdmin;

use App\Factories\Curriculum\PageFactory;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Curriculum\RespondsAfterSaving;
use App\Http\Requests\Curriculum\UndecidedMajorRequest;
use App\Services\Curriculum\Catalog\UndecidedMajors;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class UndecidedMajorController extends Controller
{
    use RespondsAfterSaving;

    /** The Super Admin's "Students without a major" page. */
    public function index(PageFactory $pages): View
    {
        return view('index', $pages->undecidedMajors()->viewData());
    }

    /** The Super Admin picks the major whose curriculum a program's undecided students follow, or none. */
    public function update(UndecidedMajorRequest $request, int $course, UndecidedMajors $majors): RedirectResponse
    {
        $majorId = $request->majorId();
        $majors->set($request->user(), $course, $majorId);

        return $this->savedRedirect(route('curricula.undecided-majors'), $majorId === null
            ? 'Saved. Students without a major get no curriculum.'
            : 'Saved. Students without a major follow the chosen major.');
    }
}
