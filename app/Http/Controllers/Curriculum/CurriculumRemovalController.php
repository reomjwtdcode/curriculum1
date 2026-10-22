<?php

namespace App\Http\Controllers\Curriculum;

use App\Exceptions\CurriculumOperationFailed;
use App\Http\Controllers\Controller;
use App\Http\Requests\Curriculum\CurriculumRemovalRequest;
use App\Http\Resources\Curriculum\CurriculumResponse;
use App\Services\Curriculum\Revision\CurriculumRemovalService;
use Illuminate\Http\RedirectResponse;

class CurriculumRemovalController extends Controller
{
    public function destroy(CurriculumRemovalRequest $request, string $curriculum, CurriculumRemovalService $removal): CurriculumResponse|RedirectResponse
    {
        try {
            $input = $request->validated();
            $removal->remove($curriculum, $input['scope'] ?? 'selected', $input['versions'] ?? null);
        } catch (CurriculumOperationFailed $exception) {
            if ($request->expectsJson()) {
                throw $exception;
            }
            report($exception);

            return redirect()->to(route('curricula.index', [], false), 303)
                ->with('curriculum-removal-error', $exception->getMessage());
        }
        session()->flash('curriculum-imported', 'Curriculum removed from the catalog.');

        if (!$request->expectsJson()) {
            return redirect()->to(route('curricula.index', [], false), 303);
        }

        return new CurriculumResponse(['redirect' => url('/')], 'Curriculum removed from the catalog.');
    }
}
