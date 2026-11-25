<?php

namespace App\Http\Controllers\Curriculum\SuperAdmin;

use App\Exceptions\CurriculumOperationFailed;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Curriculum\RespondsAfterSaving;
use App\Http\Requests\Curriculum\RemovalRequest;
use App\Http\Resources\Curriculum\ModuleResponse;
use App\Services\Curriculum\Revision\RemovalService;
use Illuminate\Http\RedirectResponse;

class RemovalController extends Controller
{
    use RespondsAfterSaving;

    /** Removes (hides) the selected versions, or the whole series, then returns to the catalog the user came from. */
    public function destroy(RemovalRequest $request, string $curriculum, RemovalService $removal): ModuleResponse|RedirectResponse
    {
        try {
            $input = $request->validated();
            $removal->remove($curriculum, $input['scope'] ?? 'selected', $input['versions'] ?? null);
        } catch (CurriculumOperationFailed $exception) {
            if ($request->expectsJson()) {
                throw $exception;
            }
            report($exception);

            return redirect()->to($request->catalogUrl(), 303)
                ->with('curriculum-error', $exception->getMessage());
        }

        return $this->saved($request, $request->catalogUrl(), 'Curriculum removed from the catalog.');
    }
}
