<?php

namespace App\Http\Controllers\Curriculum\Shared;

use App\Http\Controllers\Controller;
use App\Http\Requests\Curriculum\EntryPreviewRequest;
use App\Http\Resources\Curriculum\ModuleResponse;
use App\Services\Curriculum\Import\EntryPreview;

/** The live preview panes on the entry page. Renders posted, unsaved editor state; saves nothing. */
class EntryPreviewController extends Controller
{
    public function components(EntryPreviewRequest $request, EntryPreview $preview): ModuleResponse
    {
        return new ModuleResponse(['html' => $preview->components($request->validated())], 'Preview updated.');
    }

    public function map(EntryPreviewRequest $request, EntryPreview $preview): ModuleResponse
    {
        return new ModuleResponse(['html' => $preview->map($request->validated())], 'Preview updated.');
    }
}
