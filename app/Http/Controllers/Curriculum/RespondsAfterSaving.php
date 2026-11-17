<?php

namespace App\Http\Controllers\Curriculum;

use App\Http\Resources\Curriculum\ModuleResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The one way curriculum controllers reply after a successful save. The success message is always remembered
 * for the next page (flash key `curriculum-success`).
 * - saved():         endpoints used by forms and by JavaScript: JSON for JavaScript, a 303 redirect for forms.
 * - savedRedirect(): endpoints only used by plain forms: always a 303 redirect.
 */
trait RespondsAfterSaving
{
    /** Where to show one curriculum: the catalog with it selected (all versions, so older ones are found too). */
    protected function curriculumUrl(string $id): string
    {
        return route('curricula.index', ['curriculum' => $id, 'scope' => 'all']);
    }

    /** JSON (`redirect` plus any extra data) for JavaScript, or a 303 redirect for a plain form. */
    protected function saved(Request $request, string $url, string $message, array $data = []): ModuleResponse|RedirectResponse
    {
        if (! $request->expectsJson()) {
            return $this->savedRedirect($url, $message);
        }
        session()->flash('curriculum-success', $message);

        return new ModuleResponse([...$data, 'redirect' => $url], $message);
    }

    /** A 303 redirect ("saved, now go look here") that shows the success message on the next page. */
    protected function savedRedirect(string $url, string $message): RedirectResponse
    {
        return redirect()->to($url, 303)->with('curriculum-success', $message);
    }
}
