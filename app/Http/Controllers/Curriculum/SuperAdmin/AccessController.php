<?php

namespace App\Http\Controllers\Curriculum\SuperAdmin;

use App\Factories\Curriculum\PageFactory;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Curriculum\RespondsAfterSaving;
use App\Http\Requests\Curriculum\AccessRequest;
use App\Models\User;
use App\Services\Curriculum\Access\AccessManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class AccessController extends Controller
{
    use RespondsAfterSaving;

    /** The Super Admin's page for assigning roles and departments. */
    public function index(PageFactory $pages): View
    {
        return view('index', $pages->access()->viewData());
    }

    /** The Super Admin gives a user a role and, for chairs, a department. */
    public function update(AccessRequest $request, User $user, AccessManager $manager): RedirectResponse
    {
        $input = $request->validated();
        $manager->assignDepartment($request->user(), $user, $input['role'], $input['college'] ?? null, $input['department'] ?? null);

        return $this->savedRedirect(route('curricula.access'), 'Role and program access updated.');
    }
}
