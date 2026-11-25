<?php

namespace App\Http\Controllers\Curriculum\OadAdmin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Curriculum\RespondsAfterSaving;
use App\Http\Requests\Curriculum\OadDetailsRequest;
use App\Http\Resources\Curriculum\ModuleResponse;
use App\Services\Curriculum\Publication\OadDetailsService;
use Illuminate\Http\RedirectResponse;

class OadDetailsController extends Controller
{
    use RespondsAfterSaving;

    /** The OAD Admin saves the BOR Resolution No., form code and (approved only) CHED date of a curriculum. */
    public function update(OadDetailsRequest $request, string $curriculum, OadDetailsService $details): ModuleResponse|RedirectResponse
    {
        $details->save($curriculum, $request->details(), (string) $request->user()->getKey());

        return $this->saved($request, $this->curriculumUrl($curriculum), 'OAD details saved.');
    }
}
