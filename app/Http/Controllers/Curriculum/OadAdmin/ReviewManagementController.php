<?php

namespace App\Http\Controllers\Curriculum\OadAdmin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Curriculum\RespondsAfterSaving;
use App\Http\Requests\Curriculum\ReviewManagementRequest;
use App\Http\Resources\Curriculum\ModuleResponse;
use App\Services\Curriculum\Approval\ReviewManagement;
use Illuminate\Http\RedirectResponse;

class ReviewManagementController extends Controller
{
    use RespondsAfterSaving;

    /** The OAD Admin deletes a review remark or resets a curriculum's status to Draft, then returns to the same view. */
    public function update(ReviewManagementRequest $request, string $curriculum, ReviewManagement $reviews): ModuleResponse|RedirectResponse
    {
        $reviews->update($curriculum, $request->change());
        // Back to where the OAD Admin was: the same filters, with the same curriculum open.
        $url = route('curricula.index', [
            ...$request->validated('return_filters', []),
            'curriculum' => $request->validated('catalog_curriculum', $curriculum),
        ], false);
        $message = $request->validated('action') === 'delete-remark' ? 'Remark deleted.' : 'Curriculum status reset to Draft.';

        return $this->saved($request, $url, $message);
    }
}
