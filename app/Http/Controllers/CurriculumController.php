<?php

namespace App\Http\Controllers;

use App\Http\Requests\CurriculumEntryRequest;
use App\Services\Curriculum\CatalogComparison;
use App\Services\Curriculum\CatalogExplorer;
use App\Services\Curriculum\CatalogPage;
use App\Services\Curriculum\CurriculumImportStore;
use App\Services\Curriculum\ProgramManifest;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\ValidationException;
use Throwable;

class CurriculumController extends Controller {
    public function index(Request $request, CatalogExplorer $explorer, CatalogComparison $comparison) {
        $page = new CatalogPage($request->query());
        if ($request->expectsJson() && $page->errors) {
            throw ValidationException::withMessages($page->errors);
        }
        $data = $page->viewData($explorer, $comparison);
        $data['errors'] = (new ViewErrorBag)->put('default', new MessageBag($page->errors));
        if ($request->expectsJson()) {
            return $this->success(['html' => view('curriculum.explorer', $data)->render(), 'state' => $page->state()]);
        }

        return view('welcome', [...$data, 'screen' => 'curriculum.explorer']);
    }

    public function create(Request $request, ProgramManifest $manifest) {
        Gate::authorize('import-curricula');
        $draftToken = Crypt::encryptString(json_encode([
            'token' => (string) Str::uuid(), 'owner' => $this->owner($request),
        ], JSON_THROW_ON_ERROR));

        return view('welcome', [
            ...$manifest->entryOptions(), 'program' => '', 'draftToken' => $draftToken,
            'screen' => 'curriculum.manual-entry', 'mode' => 'manual',
        ]);
    }

    public function import(ProgramManifest $manifest) {
        Gate::authorize('import-curricula');

        return view('welcome', [
            ...$manifest->entryOptions(), 'program' => '', 'draftToken' => '',
            'screen' => 'curriculum.import', 'mode' => 'pdf',
        ]);
    }

    public function majors(Request $request, ProgramManifest $manifest) {
        Gate::authorize('import-curricula');
        $options = $manifest->entryOptions();
        $request->validate(['program' => ['required', 'string', \Illuminate\Validation\Rule::in(array_column($options['programOptions'], 'id'))]]);

        return $this->success($manifest->entryOptions($request->input('program')));
    }

    public function extract(CurriculumEntryRequest $request, CurriculumImportStore $store) {
        Gate::authorize('import-curricula');
        try {
            $preview = $store->preview($request->file('pdf'), $request->metadata(), $this->owner($request));

            return $this->success($preview, 'Review the extracted checklist before saving.');
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            return $this->failure($exception, 'Curriculum extraction failed.', 'The PDF could not be processed. Try again or enter the checklist manually.', 'pdf');
        }
    }

    public function storeManual(CurriculumEntryRequest $request, CurriculumImportStore $store) {
        Gate::authorize('import-curricula');
        try {
            $identity = json_decode(Crypt::decryptString($request->validated('draftToken')), true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($identity) || ! is_string($identity['owner'] ?? null)
                || ! hash_equals($this->owner($request), $identity['owner'])
                || ! Str::isUuid($identity['token'] ?? '')) {
                throw ValidationException::withMessages(['draftToken' => 'This form belongs to another session. Open a new manual entry form.']);
            }
        } catch (DecryptException|\JsonException $exception) {
            throw ValidationException::withMessages(['draftToken' => 'This form identity is invalid. Open a new manual entry form.']);
        }
        try {
            $id = $store->saveManual($identity['token'], $this->owner($request), $request->metadata(), $request->validated('rows'));

            return $this->saved($id);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            return $this->failure($exception, 'Manual curriculum could not be saved.', 'The curriculum could not be saved. Your entries are still here; try again.', 'rows');
        }
    }

    public function storeImport(Request $request, CurriculumImportStore $store) {
        Gate::authorize('import-curricula');
        $input = $request->validate([
            'draftToken' => ['required', 'string', 'uuid'], 'reviewed' => ['accepted'],
            'rows' => ['required', 'array', 'min:1', 'max:500'],
        ]);
        try {
            $id = $store->save($input['draftToken'], $this->owner($request), $input['rows']);

            return $this->saved($id);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            return $this->failure($exception, 'Curriculum import could not be saved.', 'The import could not be saved. Your preview is still available; try again.', 'rows');
        }
    }

    private function owner(Request $request): string {
        return hash('sha256', $request->session()->getId());
    }

    private function saved(string $id) {
        session()->flash('curriculum-imported', 'Curriculum saved as version 1.');

        return $this->success(['id' => $id, 'redirect' => url('/').'?curriculum='.rawurlencode($id)], 'Curriculum saved as version 1.');
    }

    private function success(array $data, string $message = 'Catalog updated.') {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data, 'errors' => null]);
    }

    private function failure(Throwable $exception, string $log, string $message, string $field) {
        Log::error($log, ['exception' => get_class($exception)]);

        return response()->json(['success' => false, 'message' => $message, 'data' => null, 'errors' => [$field => [$message]]], 500);
    }
}
