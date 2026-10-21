<?php

use App\Http\Controllers\Curriculum\CurriculumController;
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

Route::get('/local/roles', [\App\Http\Controllers\Curriculum\LocalRolePreviewController::class, 'index'])->name('curricula.preview');
Route::post('/local/roles', [\App\Http\Controllers\Curriculum\LocalRolePreviewController::class, 'store'])->middleware('throttle:30,1')->name('curricula.preview.store');

Route::middleware([\App\Http\Middleware\CurriculumAuthenticated::class, 'can:access-curricula'])->group(function () {
    Route::get('/curricula/access', [\App\Http\Controllers\Curriculum\CurriculumAccessController::class, 'index'])->middleware('can:curricula.manage-access')->name('curricula.access');
    Route::put('/curricula/access/{user}', [\App\Http\Controllers\Curriculum\CurriculumAccessController::class, 'update'])->middleware(['can:curricula.manage-access', 'throttle:curriculum-save'])->name('curricula.access.update');
    Route::get('/', [CurriculumController::class, 'index'])->name('curricula.index');
    Route::get('/curricula/programs', [\App\Http\Controllers\Curriculum\CurriculumProgramController::class, 'index'])->name('curricula.programs');
    Route::get('/curricula/programs/{program}', [\App\Http\Controllers\Curriculum\CurriculumProgramController::class, 'show'])->whereUuid('program')->name('curricula.programs.show');
    Route::post('/curricula/programs/{program}/review', [\App\Http\Controllers\Curriculum\CurriculumProgramController::class, 'transition'])->whereUuid('program')->middleware('throttle:curriculum-save')->name('curricula.programs.review');
    Route::get('/curricula/approvals', [\App\Http\Controllers\Curriculum\CurriculumApprovalController::class, 'index'])->middleware('can:curricula.approve')->name('curricula.approvals');
    Route::get('/curricula/approval-status', [\App\Http\Controllers\Curriculum\CurriculumApprovalController::class, 'status'])->middleware('can:curricula.view-assigned')->name('curricula.approval-status');
    Route::post('/curricula/{curriculum}/approval', [\App\Http\Controllers\Curriculum\CurriculumApprovalController::class, 'store'])
        ->where('curriculum', '(manual|import)-[a-f0-9]{64}')
        ->middleware('throttle:curriculum-save')->name('curricula.approval');
    Route::prefix('curricula')->middleware('can:import-curricula')->group(function () {
        Route::get('/programs/create', [\App\Http\Controllers\Curriculum\CurriculumProgramController::class, 'show'])->middleware('can:curricula.create')->name('curricula.programs.create');
        Route::post('/programs', [\App\Http\Controllers\Curriculum\CurriculumProgramController::class, 'save'])->middleware(['can:curricula.create', 'throttle:curriculum-save'])->name('curricula.programs.store');
        Route::put('/programs/{program}', [\App\Http\Controllers\Curriculum\CurriculumProgramController::class, 'save'])->whereUuid('program')->middleware(['can:curricula.create', 'throttle:curriculum-save'])->name('curricula.programs.update');
        Route::get('/drafts', [\App\Http\Controllers\Curriculum\CurriculumDraftController::class, 'index'])->middleware('can:manage-curriculum-drafts')->name('curricula.drafts');
        Route::post('/drafts', [\App\Http\Controllers\Curriculum\CurriculumDraftController::class, 'store'])->middleware(['can:curricula.create', 'throttle:curriculum-save'])->name('curricula.drafts.store');
        Route::get('/drafts/{draft}/edit', [\App\Http\Controllers\Curriculum\CurriculumDraftController::class, 'edit'])->whereUuid('draft')->middleware('can:curricula.create')->name('curricula.drafts.edit');
        Route::get('/{curriculum}/edit', [CurriculumController::class, 'edit'])->where('curriculum', '(manual|import)-[a-f0-9]{64}')->name('curricula.edit');
        Route::post('/{curriculum}/revisions', [CurriculumController::class, 'revise'])->where('curriculum', '(manual|import)-[a-f0-9]{64}')->middleware('throttle:curriculum-save')->name('curricula.revisions.store');
        Route::delete('/{curriculum}', [CurriculumController::class, 'destroy'])
            ->where('curriculum', '(manual|import)-[a-f0-9]{64}')
            ->middleware('throttle:curriculum-save')->name('curricula.destroy');
        Route::get('/create', [CurriculumController::class, 'create'])->middleware('can:curricula.create')->name('curricula.create');
        Route::get('/import', [CurriculumController::class, 'import'])->middleware('can:curricula.create')->name('curricula.import');
        Route::get('/majors', [CurriculumController::class, 'majors'])->name('curricula.majors');
        Route::post('/manual', [CurriculumController::class, 'storeManual'])->middleware(['can:curricula.create', 'throttle:curriculum-save'])->name('curricula.manual.store');
        Route::post('/extract', [CurriculumController::class, 'extract'])->middleware(['can:curricula.create', 'throttle:curriculum-extract'])->name('curricula.extract');
        Route::post('/imports', [CurriculumController::class, 'storeImport'])->middleware(['can:curricula.create', 'throttle:curriculum-save'])->name('curricula.imports.store');
    });
});
