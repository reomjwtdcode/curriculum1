<?php

namespace App\Http\Controllers\Curriculum\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Curriculum\RespondsAfterSaving;
use App\Http\Requests\Curriculum\VersionRequest;
use App\Http\Resources\Curriculum\ModuleResponse;
use App\Services\Curriculum\Revision\VersionService;
use Illuminate\Http\RedirectResponse;

class VersionController extends Controller
{
    use RespondsAfterSaving;

    /** The Super Admin sets or resets the version number of an approved curriculum. */
    public function update(VersionRequest $request, string $curriculum, VersionService $versions): ModuleResponse|RedirectResponse
    {
        $versions->set($curriculum, $request->change());

        return $this->saved($request, $this->curriculumUrl($curriculum), 'Curriculum version set to V'.$request->validated('version').'.');
    }
}
