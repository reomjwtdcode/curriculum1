<?php

use App\Http\Controllers\Curriculum\Account\LoginController;
use App\Http\Controllers\Curriculum\Account\PasswordController;
use App\Http\Controllers\Curriculum\Chair\ApprovalStatusController;
use App\Http\Controllers\Curriculum\Chair\EntryController;
use App\Http\Controllers\Curriculum\OadAdmin\OadDetailsController;
use App\Http\Controllers\Curriculum\OadAdmin\ReviewManagementController;
use App\Http\Controllers\Curriculum\Oloi\ApprovalQueueController;
use App\Http\Controllers\Curriculum\Shared\ApprovalActionController;
use App\Http\Controllers\Curriculum\Shared\CatalogController;
use App\Http\Controllers\Curriculum\Shared\ChangeLogController;
use App\Http\Controllers\Curriculum\Shared\DraftController;
use App\Http\Controllers\Curriculum\Shared\EntryPreviewController;
use App\Http\Controllers\Curriculum\Shared\LocalRolePreviewController;
use App\Http\Controllers\Curriculum\Shared\ProgramController;
use App\Http\Controllers\Curriculum\Shared\RevisionController;
use App\Http\Controllers\Curriculum\SuperAdmin\AccessController;
use App\Http\Controllers\Curriculum\SuperAdmin\AccountController;
use App\Http\Controllers\Curriculum\SuperAdmin\RemovalController;
use App\Http\Controllers\Curriculum\SuperAdmin\UndecidedMajorController;
use App\Http\Controllers\Curriculum\SuperAdmin\VersionController;
use App\Http\Middleware\CurriculumAuthenticated;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\OwnLoginOnly;
use App\Http\Middleware\OwnLoginSession;
use App\Services\Curriculum\Validation\CurriculumId;
use Illuminate\Support\Facades\Route;

/*
| Curriculum module routes.
| - Every route below the role preview needs a signed-in user who may use the module (can:access-curricula).
| - Each route keeps ONE coarse guard (can:…); record-level checks happen in the services through AccessScope.
| - Every {curriculum} parameter must be a curriculum record ID (manual-… or import-…).
*/

// Local development only: sign in as a sample user of each role (Super Admin, OAD Admin, OLOI Approver, OLOI
// Viewer, Department Chair).
Route::get('/local/roles', [LocalRolePreviewController::class, 'index'])->name('curricula.preview');
Route::post('/local/roles', [LocalRolePreviewController::class, 'store'])->middleware('throttle:30,1')->name('curricula.preview.store');

// The module's own login (MD/32). Every route here answers 404 while CURRICULUM_OWN_LOGIN is off.
Route::middleware(OwnLoginOnly::class)->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/login', [LoginController::class, 'create'])->name('login');
        Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:curriculum-login')->name('login.store');
    });
    Route::post('/logout', [LoginController::class, 'destroy'])->middleware(CurriculumAuthenticated::class)->name('logout');
    // Any signed-in person (no module role needed) changes their own password, also when forced to after a temporary one.
    Route::middleware([CurriculumAuthenticated::class, OwnLoginSession::class])->group(function () {
        Route::get('/account/password', [PasswordController::class, 'edit'])->name('account.password');
        Route::put('/account/password', [PasswordController::class, 'update'])->middleware('throttle:curriculum-save')->name('account.password.update');
    });
});

Route::middleware([CurriculumAuthenticated::class, OwnLoginSession::class, EnsurePasswordChanged::class, 'can:access-curricula'])
    ->where(['curriculum' => CurriculumId::PATTERN])
    ->group(function () {
        // The catalog (main page).
        Route::get('/', [CatalogController::class, 'index'])->name('curricula.index');

        Route::prefix('curricula')->name('curricula.')->group(function () {
            // Super Admin: roles, access and accounts.
            Route::middleware('can:curricula.manage-access')->group(function () {
                Route::get('/access', [AccessController::class, 'index'])->name('access');
                Route::put('/access/{user}', [AccessController::class, 'update'])->middleware('throttle:curriculum-save')->name('access.update');
                // Accounts of the module's own login (MD/32); 404 while CURRICULUM_OWN_LOGIN is off.
                Route::middleware([OwnLoginOnly::class, 'throttle:curriculum-save'])->group(function () {
                    Route::post('/access/users', [AccountController::class, 'store'])->name('access.users.store');
                    Route::put('/access/{user}/password', [AccountController::class, 'password'])->name('access.password');
                    Route::put('/access/{user}/status', [AccountController::class, 'status'])->name('access.status');
                });
            });

            // Super Admin: the major each program's students without a major follow (EffectiveCurricula, step 3).
            Route::middleware('can:curricula.manage-version')->group(function () {
                Route::get('/undecided-majors', [UndecidedMajorController::class, 'index'])->name('undecided-majors');
                Route::put('/undecided-majors/{course}', [UndecidedMajorController::class, 'update'])
                    ->whereNumber('course')->middleware('throttle:curriculum-save')->name('undecided-majors.update');
            });

            // Admin tools on one curriculum: review management and OAD details (OAD Admin), version and removal
            // (Super Admin only).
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
            // and AccessScope::canDownloadChangeLog (change log). All need curricula.download (not the OLOI Viewer).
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
            // The Super Admin sets which department owns a requested program (its chairs get the program).
            Route::put('/programs/{program}/department', [ProgramController::class, 'department'])
                ->whereUuid('program')->middleware(['can:curricula.manage-access', 'throttle:curriculum-save'])
                ->name('programs.department');

            // Approval: the OLOI Approver's queue, the Chair's status page, and the submit/approve/return buttons.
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
