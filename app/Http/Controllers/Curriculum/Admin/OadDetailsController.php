<?php

namespace App\Http\Controllers\Curriculum\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Curriculum\RespondsAfterSaving;
use App\Http\Requests\Curriculum\OadDetailsRequest;
use App\Http\Resources\Curriculum\ModuleResponse;
use App\Services\Curriculum\Publication\OadDetailsService;
use Illuminate\Http\RedirectResponse;

class OadDetailsController extends Controller
{
    use RespondsAfterSaving;

    /** OAD (Admin) saves the BOR Resolution No. and form code of an approved curriculum. */
    public function update(OadDetailsRequest $request, string $curriculum, OadDetailsService $details): ModuleResponse|RedirectResponse
    {
        $details->save($curriculum, $request->borResolution(), $request->formCode(), (string) $request->user()->getKey());

        return $this->saved($request, $this->curriculumUrl($curriculum), 'OAD details saved.');
    }
}
