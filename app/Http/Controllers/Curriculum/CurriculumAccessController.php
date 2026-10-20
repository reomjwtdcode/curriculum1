<?php

namespace App\Http\Controllers\Curriculum;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Curriculum\Access\CurriculumAccessManager;
use App\Services\Curriculum\Access\CurriculumRoles;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CurriculumAccessController extends Controller
{
    public function index(\App\Factories\Curriculum\CurriculumPageFactory $pages)
    {
        return view('index', $pages->access()->viewData());
    }

    public function update(Request $request, User $user, CurriculumAccessManager $manager)
    {
        $input = $request->validate([
            'role' => ['required', Rule::in(array_keys(CurriculumRoles::PERMISSIONS))],
            'college' => ['nullable', 'string'],
        ]);
        $manager->assignCollege($request->user(), $user, $input['role'], $input['college'] ?? null);

        return redirect()->route('curricula.access')->with('access-saved', 'Role and program access updated.');
    }
}
