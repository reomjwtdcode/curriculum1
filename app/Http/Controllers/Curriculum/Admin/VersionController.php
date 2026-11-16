<?php

namespace App\Http\Controllers\Curriculum\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Curriculum\VersionRequest;
use App\Http\Resources\Curriculum\ModuleResponse;
use App\Services\Curriculum\Revision\VersionService;
use Illuminate\Http\RedirectResponse;

class VersionController extends Controller
{
    public function update(VersionRequest $request, string $curriculum, VersionService $versions): ModuleResponse|RedirectResponse
    {
        $versions->set($curriculum, $request->change());
        $url = route('curricula.index', ['curriculum' => $curriculum, 'scope' => 'all']);
        $message = 'Curriculum version set to V'.$request->validated('version').'.';

        return $request->expectsJson()
            ? new ModuleResponse(['redirect' => $url], $message)
            : redirect()->to($url, 303)->with('curriculum-imported', $message);
    }
}
