<?php

namespace App\Http\Controllers\Curriculum\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Curriculum\OadDetailsRequest;
use App\Http\Resources\Curriculum\ModuleResponse;
use App\Services\Curriculum\Publication\OadDetailsService;
use Illuminate\Http\RedirectResponse;

class OadDetailsController extends Controller
{
    public function update(OadDetailsRequest $request, string $curriculum, OadDetailsService $details): ModuleResponse|RedirectResponse
    {
        $details->save($curriculum, $request->borResolution(), $request->formCode(), (string) $request->user()->getKey());
        $url = route('curricula.index', ['curriculum' => $curriculum, 'scope' => 'all']);
        $message = 'OAD details saved.';

        return $request->expectsJson()
            ? new ModuleResponse(['redirect' => $url], $message)
            : redirect()->to($url, 303)->with('curriculum-success', $message);
    }
}
