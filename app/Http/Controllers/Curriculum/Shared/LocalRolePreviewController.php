<?php

namespace App\Http\Controllers\Curriculum\Shared;

use App\Http\Controllers\Controller;
use App\Models\User;
use Database\Seeders\LocalCurriculumUserSeeder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class LocalRolePreviewController extends Controller
{
    /** Local development only: the page for signing in as one of the sample users (one per role). */
    public function index(): View
    {
        $this->ensureLocal();

        return view('index', [
            'screen' => 'curriculum.shared.access.role-preview', 'mode' => 'manual',
            'sampleUsers' => LocalCurriculumUserSeeder::USERS,
        ]);
    }

    /** Local development only: signs in as the chosen sample user. */
    public function store(Request $request): RedirectResponse
    {
        $this->ensureLocal();
        $input = $request->validate(['role' => ['required', Rule::in(array_keys(LocalCurriculumUserSeeder::USERS))]]);
        $user = User::where('email', $input['role'].'@curriculum.local.invalid')->firstOrFail();
        // A clean session per switch: with the module's own login on (MD/32), the previous sample user's stored
        // password fingerprint would otherwise sign the new one out on the next page (OwnLoginSession).
        $request->session()->invalidate();
        Auth::guard('web')->login($user);
        $request->session()->regenerateToken();

        return redirect()->route('curricula.index');
    }

    private function ensureLocal(): void
    {
        abort_unless(app()->environment('local') && config('curriculum_access.local_preview'), 404);
    }
}
