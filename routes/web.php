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

Route::get('/', [CurriculumController::class, 'index'])->name('curricula.index');

Route::prefix('curricula')->middleware('can:import-curricula')->group(function () {
    Route::get('/{curriculum}/edit', [CurriculumController::class, 'edit'])->where('curriculum', '(manual|import)-[a-f0-9]{64}')->name('curricula.edit');
    Route::post('/{curriculum}/revisions', [CurriculumController::class, 'revise'])->where('curriculum', '(manual|import)-[a-f0-9]{64}')->middleware('throttle:curriculum-save')->name('curricula.revisions.store');
    Route::delete('/{curriculum}', [CurriculumController::class, 'destroy'])
        ->where('curriculum', '(manual|import)-[a-f0-9]{64}')
        ->middleware('throttle:curriculum-save')->name('curricula.destroy');
    Route::get('/create', [CurriculumController::class, 'create'])->name('curricula.create');
    Route::get('/import', [CurriculumController::class, 'import'])->name('curricula.import');
    Route::get('/majors', [CurriculumController::class, 'majors'])->name('curricula.majors');
    Route::post('/manual', [CurriculumController::class, 'storeManual'])->middleware('throttle:curriculum-save')->name('curricula.manual.store');
    Route::post('/extract', [CurriculumController::class, 'extract'])->middleware('throttle:curriculum-extract')->name('curricula.extract');
    Route::post('/imports', [CurriculumController::class, 'storeImport'])->middleware('throttle:curriculum-save')->name('curricula.imports.store');
});
