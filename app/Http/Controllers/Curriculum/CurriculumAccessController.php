<?php

namespace App\Http\Controllers\Curriculum;

use App\Factories\Curriculum\CurriculumPageFactory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Curriculum\CurriculumAccessRequest;
use App\Models\User;
use App\Services\Curriculum\Access\CurriculumAccessManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class CurriculumAccessController extends Controller
{
    public function index(CurriculumPageFactory $pages): View
    {
        return view('index', $pages->access()->viewData());
    }

    public function update(CurriculumAccessRequest $request, User $user, CurriculumAccessManager $manager): RedirectResponse
    {
        $input = $request->validated();
        $manager->assignDepartment($request->user(), $user, $input['role'], $input['college'] ?? null, $input['department'] ?? null);

        return redirect()->route('curricula.access')->with('access-saved', 'Role and program access updated.');
    }
}
