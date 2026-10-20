<?php

namespace App\Http\Controllers\Curriculum;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Curriculum\Access\CurriculumAccessManager;
use App\Services\Curriculum\Access\CurriculumRoles;
use App\Services\Curriculum\Reference\ProgramManifest;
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
            'programs' => ['sometimes', 'array', 'max:100'],
            'programs.*' => ['required', 'string', 'distinct', Rule::in(array_column(app(ProgramManifest::class)->reference()['programs'], 'id'))],
        ]);
        $manager->assign($request->user(), $user, $input['role'], $input['programs'] ?? []);

        return redirect()->route('curricula.access')->with('access-saved', 'Role and program access updated.');
    }
}
