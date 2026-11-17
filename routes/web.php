<?php

use App\Http\Controllers\Curriculum\Admin\AccessController;
use App\Http\Controllers\Curriculum\Chair\ApprovalStatusController;
use App\Http\Controllers\Curriculum\Chair\EntryController;
use App\Http\Controllers\Curriculum\Oloi\ApprovalQueueController;
use App\Http\Controllers\Curriculum\Shared\ApprovalActionController;
use App\Http\Controllers\Curriculum\Shared\CatalogController;
use App\Http\Controllers\Curriculum\Shared\DraftController;
use App\Http\Controllers\Curriculum\Shared\LocalRolePreviewController;
use App\Http\Controllers\Curriculum\Shared\ProgramController;
use App\Http\Controllers\Curriculum\Shared\RemovalController;
use App\Http\Controllers\Curriculum\Shared\RevisionController;
use App\Http\Middleware\CurriculumAuthenticated;
use App\Services\Curriculum\Validation\CurriculumId;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/local/roles', [LocalRolePreviewController::class, 'index'])->name('curricula.preview');
Route::post('/local/roles', [LocalRolePreviewController::class, 'store'])->middleware('throttle:30,1')->name('curricula.preview.store');

// Every {curriculum} parameter in this module must be a curriculum record ID.
Route::middleware([CurriculumAuthenticated::class, 'can:access-curricula'])
    ->where(['curriculum' => CurriculumId::PATTERN])
    ->group(function () {
        Route::get('/curricula/access', [AccessController::class, 'index'])->middleware('can:curricula.manage-access')->name('curricula.access');
        Route::put('/curricula/access/{user}', [AccessController::class, 'update'])->middleware(['can:curricula.manage-access', 'throttle:curriculum-save'])->name('curricula.access.update');
        Route::get('/', [CatalogController::class, 'index'])->name('curricula.index');
        Route::post('/curricula/{curriculum}/review-management', [\App\Http\Controllers\Curriculum\Admin\ReviewManagementController::class, 'update'])
            ->middleware(['can:curricula.manage-review', 'throttle:curriculum-save'])->name('curricula.review.manage');
        Route::put('/curricula/{curriculum}/version', [\App\Http\Controllers\Curriculum\Admin\VersionController::class, 'update'])
            ->middleware(['can:curricula.manage-version', 'throttle:curriculum-save'])->name('curricula.version.update');
        Route::put('/curricula/{curriculum}/oad-details', [\App\Http\Controllers\Curriculum\Admin\OadDetailsController::class, 'update'])
            ->middleware(['can:curricula.manage-oad-details', 'throttle:curriculum-save'])->name('curricula.oad-details.update');
        Route::delete('/curricula/{curriculum}', [RemovalController::class, 'destroy'])
            ->middleware(['can:curricula.remove', 'throttle:curriculum-save'])->name('curricula.destroy');
        Route::get('/curricula/{curriculum}/download', [CatalogController::class, 'downloadProgramOfStudy'])
            ->middleware('throttle:20,1')->name('curricula.download.program-of-study');
        Route::get('/curricula/{curriculum}/download/oad-checklist', [CatalogController::class, 'downloadOadChecklist'])
            ->middleware('throttle:20,1')->name('curricula.download.oad-checklist');
        Route::get('/curricula/programs', [ProgramController::class, 'index'])->name('curricula.programs');
        Route::get('/curricula/programs/{program}', [ProgramController::class, 'show'])->whereUuid('program')->name('curricula.programs.show');
        Route::post('/curricula/programs/{program}/review', [ProgramController::class, 'transition'])->whereUuid('program')->middleware('throttle:curriculum-save')->name('curricula.programs.review');
        Route::get('/curricula/approvals', [ApprovalQueueController::class, 'index'])->middleware('can:curricula.approve')->name('curricula.approvals');
        Route::get('/curricula/approval-status', [ApprovalStatusController::class, 'index'])->middleware('can:curricula.view-assigned')->name('curricula.approval-status');
        Route::post('/curricula/{curriculum}/approval', [ApprovalActionController::class, 'store'])
            ->middleware('throttle:curriculum-save')->name('curricula.approval');
            
        Route::prefix('curricula')->middleware('can:import-curricula')->group(function () {
            Route::get('/programs/create', [ProgramController::class, 'show'])->middleware('can:curricula.create')->name('curricula.programs.create');
            Route::post('/programs', [ProgramController::class, 'save'])->middleware(['can:curricula.create', 'throttle:curriculum-save'])->name('curricula.programs.store');
            Route::put('/programs/{program}', [ProgramController::class, 'save'])->whereUuid('program')->middleware(['can:curricula.create', 'throttle:curriculum-save'])->name('curricula.programs.update');
            Route::get('/drafts', [DraftController::class, 'index'])->middleware('can:manage-curriculum-drafts')->name('curricula.drafts');
            Route::post('/drafts', [DraftController::class, 'store'])->middleware(['can:curricula.create', 'throttle:curriculum-save'])->name('curricula.drafts.store');
            Route::get('/drafts/{draft}/edit', [DraftController::class, 'edit'])->whereUuid('draft')->middleware('can:curricula.create')->name('curricula.drafts.edit');
            Route::get('/{curriculum}/edit', [RevisionController::class, 'edit'])->name('curricula.edit');
            Route::post('/{curriculum}/revisions', [RevisionController::class, 'revise'])->middleware('throttle:curriculum-save')->name('curricula.revisions.store');
            Route::get('/create', [EntryController::class, 'create'])->middleware('can:curricula.create')->name('curricula.create');
            Route::get('/import', [EntryController::class, 'import'])->middleware('can:curricula.create')->name('curricula.import');
            Route::get('/majors', [EntryController::class, 'majors'])->name('curricula.majors');
            Route::post('/manual', [EntryController::class, 'storeManual'])->middleware(['can:curricula.create', 'throttle:curriculum-save'])->name('curricula.manual.store');
            Route::post('/extract', [EntryController::class, 'extract'])->middleware(['can:curricula.create', 'throttle:curriculum-extract'])->name('curricula.extract');
            Route::post('/imports', [EntryController::class, 'storeImport'])->middleware(['can:curricula.create', 'throttle:curriculum-save'])->name('curricula.imports.store');
        });
    });
