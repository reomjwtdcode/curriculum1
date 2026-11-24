<?php

use App\Http\Controllers\Curriculum\Admin\AccessController;
use App\Http\Controllers\Curriculum\Admin\OadDetailsController;
use App\Http\Controllers\Curriculum\Admin\ReviewManagementController;
use App\Http\Controllers\Curriculum\Admin\VersionController;
use App\Http\Controllers\Curriculum\Chair\ApprovalStatusController;
use App\Http\Controllers\Curriculum\Chair\EntryController;
use App\Http\Controllers\Curriculum\Oloi\ApprovalQueueController;
use App\Http\Controllers\Curriculum\Shared\ApprovalActionController;
use App\Http\Controllers\Curriculum\Shared\CatalogController;
use App\Http\Controllers\Curriculum\Shared\ChangeLogController;
use App\Http\Controllers\Curriculum\Shared\DraftController;
use App\Http\Controllers\Curriculum\Shared\EntryPreviewController;
use App\Http\Controllers\Curriculum\Shared\LocalRolePreviewController;
use App\Http\Controllers\Curriculum\Shared\ProgramController;
use App\Http\Controllers\Curriculum\Shared\RemovalController;
use App\Http\Controllers\Curriculum\Shared\RevisionController;
use App\Http\Controllers\Curriculum\Shared\SemesterCommentController;
use App\Http\Middleware\CurriculumAuthenticated;
use App\Services\Curriculum\Validation\CurriculumId;
use Illuminate\Support\Facades\Route;

/*
| Curriculum module routes.
| - Every route below the role preview needs a signed-in user who may use the module (can:access-curricula).
| - Each route keeps ONE coarse guard (can:…); record-level checks happen in the services through AccessScope.
| - Every {curriculum} parameter must be a curriculum record ID (manual-… or import-…).
*/

// Local development only: sign in as a sample Admin / Chair / OLOI.
Route::get('/local/roles', [LocalRolePreviewController::class, 'index'])->name('curricula.preview');
Route::post('/local/roles', [LocalRolePreviewController::class, 'store'])->middleware('throttle:30,1')->name('curricula.preview.store');

Route::middleware([CurriculumAuthenticated::class, 'can:access-curricula'])
    ->where(['curriculum' => CurriculumId::PATTERN])
    ->group(function () {
        // The catalog (main page).
        Route::get('/', [CatalogController::class, 'index'])->name('curricula.index');

        Route::prefix('curricula')->name('curricula.')->group(function () {
            // Admin: roles and access.
            Route::middleware('can:curricula.manage-access')->group(function () {
                Route::get('/access', [AccessController::class, 'index'])->name('access');
                Route::put('/access/{user}', [AccessController::class, 'update'])->middleware('throttle:curriculum-save')->name('access.update');
            });

            // Admin tools on one curriculum, and removal.
            Route::middleware('throttle:curriculum-save')->group(function () {
                Route::post('/{curriculum}/review-management', [ReviewManagementController::class, 'update'])
                    ->middleware('can:curricula.manage-review')->name('review.manage');
                Route::put('/{curriculum}/version', [VersionController::class, 'update'])
                    ->middleware('can:curricula.manage-version')->name('version.update');
                Route::put('/{curriculum}/oad-details', [OadDetailsController::class, 'update'])
                    ->middleware('can:curricula.manage-oad-details')->name('oad-details.update');
                Route::delete('/{curriculum}', [RemovalController::class, 'destroy'])
                    ->middleware('can:curricula.remove')->name('destroy');
            });

            // PDF downloads, checked per record: AccessScope::canDownload (Program of Study Final Version, OAD
            // Checklist), AccessScope::canDownloadChedSubmission (Program of Study for CHED, while Waiting for CHED)
            // and AccessScope::canViewChangeLog (change log).
            Route::middleware('throttle:20,1')->group(function () {
                Route::get('/{curriculum}/download', [CatalogController::class, 'downloadProgramOfStudy'])->name('download.program-of-study');
                Route::get('/{curriculum}/download/ched-submission', [CatalogController::class, 'downloadChedSubmission'])->name('download.ched-submission');
                Route::get('/{curriculum}/download/oad-checklist', [CatalogController::class, 'downloadOadChecklist'])->name('download.oad-checklist');
                Route::get('/{curriculum}/change-log/download', [ChangeLogController::class, 'download'])->name('change-log.download');
            });

            // Change log of a curriculum (who may see it is checked per record in AccessScope::canViewChangeLog).
            Route::get('/{curriculum}/change-log', [ChangeLogController::class, 'index'])->name('change-log');

            // Program requests: list, view and review.
            Route::get('/programs', [ProgramController::class, 'index'])->name('programs');
            Route::get('/programs/{program}', [ProgramController::class, 'show'])->whereUuid('program')->name('programs.show');
            Route::post('/programs/{program}/review', [ProgramController::class, 'transition'])
                ->whereUuid('program')->middleware('throttle:curriculum-save')->name('programs.review');
            // Admin sets which department owns a requested program (its chairs get the program).
            Route::put('/programs/{program}/department', [ProgramController::class, 'department'])
                ->whereUuid('program')->middleware(['can:curricula.manage-access', 'throttle:curriculum-save'])
                ->name('programs.department');

            // Approval: OLOI's queue, the Chair's status page, and the submit/approve/return buttons.
            Route::get('/approvals', [ApprovalQueueController::class, 'index'])->middleware('can:curricula.approve')->name('approvals');
            Route::get('/approval-status', [ApprovalStatusController::class, 'index'])->middleware('can:curricula.view-assigned')->name('approval-status');
            Route::post('/{curriculum}/approval', [ApprovalActionController::class, 'store'])->middleware('throttle:curriculum-save')->name('approval');

            // Creating and editing curricula and program requests.
            Route::middleware('can:import-curricula')->group(function () {
                Route::get('/programs/create', [ProgramController::class, 'show'])->middleware('can:curricula.create')->name('programs.create');
                Route::post('/programs', [ProgramController::class, 'save'])
                    ->middleware(['can:curricula.create', 'throttle:curriculum-save'])->name('programs.store');
                Route::put('/programs/{program}', [ProgramController::class, 'save'])
                    ->whereUuid('program')->middleware(['can:curricula.create', 'throttle:curriculum-save'])->name('programs.update');

                // Unfinished drafts.
                Route::get('/drafts', [DraftController::class, 'index'])->middleware('can:manage-curriculum-drafts')->name('drafts');
                Route::post('/drafts', [DraftController::class, 'store'])
                    ->middleware(['can:curricula.create', 'throttle:curriculum-save'])->name('drafts.store');
                Route::get('/drafts/{draft}/edit', [DraftController::class, 'edit'])
                    ->whereUuid('draft')->middleware('can:curricula.create')->name('drafts.edit');

                // Live preview beside the editors: renders unsaved editor state, saves nothing.
                Route::post('/preview/components', [EntryPreviewController::class, 'components'])
                    ->middleware('throttle:curriculum-preview')->name('preview.components');
                Route::post('/preview/map', [EntryPreviewController::class, 'map'])
                    ->middleware('throttle:curriculum-preview')->name('preview.map');

                // Editing an existing curriculum (makes a proposal / the next version).
                Route::get('/{curriculum}/edit', [RevisionController::class, 'edit'])->name('edit');
                Route::post('/{curriculum}/revisions', [RevisionController::class, 'revise'])->middleware('throttle:curriculum-save')->name('revisions.store');
                // The Chair's comments on the semesters of a returned curriculum (AccessScope::canCommentOnSemesters).
                Route::put('/{curriculum}/semester-comments', [SemesterCommentController::class, 'update'])
                    ->middleware('throttle:curriculum-save')->name('semester-comments.update');

                // New curriculum: typed in, or from a PDF.
                Route::middleware('can:curricula.create')->group(function () {
                    Route::get('/create', [EntryController::class, 'create'])->name('create');
                    Route::get('/import', [EntryController::class, 'import'])->name('import');
                    Route::post('/manual', [EntryController::class, 'storeManual'])->middleware('throttle:curriculum-save')->name('manual.store');
                    Route::post('/extract', [EntryController::class, 'extract'])->middleware('throttle:curriculum-extract')->name('extract');
                    Route::post('/imports', [EntryController::class, 'storeImport'])->middleware('throttle:curriculum-save')->name('imports.store');
                });
                Route::get('/majors', [EntryController::class, 'majors'])->name('majors');
            });
        });
    });
