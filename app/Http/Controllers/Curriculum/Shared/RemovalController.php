<?php

namespace App\Http\Controllers\Curriculum\Shared;

use App\Exceptions\CurriculumOperationFailed;
use App\Http\Controllers\Controller;
use App\Http\Requests\Curriculum\RemovalRequest;
use App\Http\Resources\Curriculum\ModuleResponse;
use App\Services\Curriculum\Revision\RemovalService;
use Illuminate\Http\RedirectResponse;

class RemovalController extends Controller
{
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

            return redirect()->to(route('curricula.index', [], false), 303)
                ->with('curriculum-removal-error', $exception->getMessage());
        }
        session()->flash('curriculum-imported', 'Curriculum removed from the catalog.');

        if (!$request->expectsJson()) {
            return redirect()->to(route('curricula.index', [], false), 303);
        }

        return new ModuleResponse(['redirect' => url('/')], 'Curriculum removed from the catalog.');
    }
}
