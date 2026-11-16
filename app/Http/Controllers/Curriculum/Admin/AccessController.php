<?php

namespace App\Http\Controllers\Curriculum\Admin;

use App\Factories\Curriculum\PageFactory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Curriculum\AccessRequest;
use App\Models\User;
use App\Services\Curriculum\Access\AccessManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class AccessController extends Controller
{
    public function index(PageFactory $pages): View
    {
        return view('index', $pages->access()->viewData());
    }

    public function update(AccessRequest $request, User $user, AccessManager $manager): RedirectResponse
    {
        $input = $request->validated();
        $manager->assignDepartment($request->user(), $user, $input['role'], $input['college'] ?? null, $input['department'] ?? null);

        return redirect()->route('curricula.access')->with('curriculum-success', 'Role and program access updated.');
    }
}
