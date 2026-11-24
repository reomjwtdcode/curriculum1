<?php

namespace App\Http\Controllers\Curriculum\Shared;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Curriculum\RespondsAfterSaving;
use App\Http\Requests\Curriculum\SemesterCommentRequest;
use App\Http\Resources\Curriculum\ModuleResponse;
use App\Services\Curriculum\Approval\SemesterComments;
use Illuminate\Http\RedirectResponse;

/** The Department Chair's note on one semester of a draft or returned curriculum (stored as a semester comment). */
class SemesterCommentController extends Controller
{
    use RespondsAfterSaving;

    /** Saves the note; an empty note removes it. */
    public function update(SemesterCommentRequest $request, string $curriculum, SemesterComments $comments): ModuleResponse|RedirectResponse
    {
        $input = $request->validated();
        $comments->save($request->user(), $curriculum, (int) $input['year_level'], (int) $input['semester'], $input['comment'] ?? null);

        return $this->saved($request, $this->curriculumUrl($curriculum), trim($input['comment'] ?? '') === ''
            ? 'Semester note removed.' : 'Semester note saved.');
    }
}
