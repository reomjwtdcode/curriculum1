<?php

namespace App\Http\Controllers\Curriculum\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Curriculum\ReviewManagementRequest;
use App\Http\Resources\Curriculum\ModuleResponse;
use App\Services\Curriculum\Approval\ReviewManagement;
use Illuminate\Http\RedirectResponse;

class ReviewManagementController extends Controller
{
    public function update(ReviewManagementRequest $request, string $curriculum, ReviewManagement $reviews): ModuleResponse|RedirectResponse
    {
        $reviews->update($curriculum, $request->change());
        $url = route('curricula.index', [
            ...$request->validated('return_filters', []),
            'curriculum' => $request->validated('catalog_curriculum', $curriculum),
        ], false);
        $message = $request->validated('action') === 'delete-remark' ? 'Remark deleted.' : 'Curriculum status reset to Draft.';

        return $request->expectsJson()
            ? new ModuleResponse(['redirect' => $url], $message)
            : redirect()->to($url, 303)->with('curriculum-imported', $message);
    }
}
