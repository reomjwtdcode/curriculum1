<?php

use App\Http\Controllers\Curriculum\CurriculumAccessController;
use App\Http\Controllers\Curriculum\CurriculumApprovalController;
use App\Http\Controllers\Curriculum\CurriculumController;
use App\Http\Controllers\Curriculum\CurriculumDraftController;
use App\Http\Controllers\Curriculum\CurriculumEntryController;
use App\Http\Controllers\Curriculum\CurriculumProgramController;
use App\Http\Controllers\Curriculum\CurriculumRemovalController;
use App\Http\Controllers\Curriculum\CurriculumRevisionController;
use App\Http\Controllers\Curriculum\LocalRolePreviewController;
use App\Http\Middleware\CurriculumAuthenticated;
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

Route::middleware([CurriculumAuthenticated::class, 'can:access-curricula'])->group(function () {
    Route::get('/curricula/access', [CurriculumAccessController::class, 'index'])->middleware('can:curricula.manage-access')->name('curricula.access');
    Route::put('/curricula/access/{user}', [CurriculumAccessController::class, 'update'])->middleware(['can:curricula.manage-access', 'throttle:curriculum-save'])->name('curricula.access.update');
    Route::get('/', [CurriculumController::class, 'index'])->name('curricula.index');
    Route::get('/curricula/programs', [CurriculumProgramController::class, 'index'])->name('curricula.programs');
    Route::get('/curricula/programs/{program}', [CurriculumProgramController::class, 'show'])->whereUuid('program')->name('curricula.programs.show');
    Route::post('/curricula/programs/{program}/review', [CurriculumProgramController::class, 'transition'])->whereUuid('program')->middleware('throttle:curriculum-save')->name('curricula.programs.review');
    Route::get('/curricula/approvals', [CurriculumApprovalController::class, 'index'])->middleware('can:curricula.approve')->name('curricula.approvals');
    Route::get('/curricula/approval-status', [CurriculumApprovalController::class, 'status'])->middleware('can:curricula.view-assigned')->name('curricula.approval-status');
    Route::post('/curricula/{curriculum}/approval', [CurriculumApprovalController::class, 'store'])
        ->where('curriculum', '(manual|import)-[a-f0-9]{64}')
        ->middleware('throttle:curriculum-save')->name('curricula.approval');
    Route::prefix('curricula')->middleware('can:import-curricula')->group(function () {
        Route::get('/programs/create', [CurriculumProgramController::class, 'show'])->middleware('can:curricula.create')->name('curricula.programs.create');
        Route::post('/programs', [CurriculumProgramController::class, 'save'])->middleware(['can:curricula.create', 'throttle:curriculum-save'])->name('curricula.programs.store');
        Route::put('/programs/{program}', [CurriculumProgramController::class, 'save'])->whereUuid('program')->middleware(['can:curricula.create', 'throttle:curriculum-save'])->name('curricula.programs.update');
        Route::get('/drafts', [CurriculumDraftController::class, 'index'])->middleware('can:manage-curriculum-drafts')->name('curricula.drafts');
        Route::post('/drafts', [CurriculumDraftController::class, 'store'])->middleware(['can:curricula.create', 'throttle:curriculum-save'])->name('curricula.drafts.store');
        Route::get('/drafts/{draft}/edit', [CurriculumDraftController::class, 'edit'])->whereUuid('draft')->middleware('can:curricula.create')->name('curricula.drafts.edit');
        Route::get('/{curriculum}/edit', [CurriculumRevisionController::class, 'edit'])->where('curriculum', '(manual|import)-[a-f0-9]{64}')->name('curricula.edit');
        Route::post('/{curriculum}/revisions', [CurriculumRevisionController::class, 'revise'])->where('curriculum', '(manual|import)-[a-f0-9]{64}')->middleware('throttle:curriculum-save')->name('curricula.revisions.store');
        Route::delete('/{curriculum}', [CurriculumRemovalController::class, 'destroy'])
            ->where('curriculum', '(manual|import)-[a-f0-9]{64}')
            ->middleware('throttle:curriculum-save')->name('curricula.destroy');
        Route::get('/create', [CurriculumEntryController::class, 'create'])->middleware('can:curricula.create')->name('curricula.create');
        Route::get('/import', [CurriculumEntryController::class, 'import'])->middleware('can:curricula.create')->name('curricula.import');
        Route::get('/majors', [CurriculumEntryController::class, 'majors'])->name('curricula.majors');
        Route::post('/manual', [CurriculumEntryController::class, 'storeManual'])->middleware(['can:curricula.create', 'throttle:curriculum-save'])->name('curricula.manual.store');
        Route::post('/extract', [CurriculumEntryController::class, 'extract'])->middleware(['can:curricula.create', 'throttle:curriculum-extract'])->name('curricula.extract');
        Route::post('/imports', [CurriculumEntryController::class, 'storeImport'])->middleware(['can:curricula.create', 'throttle:curriculum-save'])->name('curricula.imports.store');
    });
});
