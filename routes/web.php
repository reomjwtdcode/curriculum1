<?php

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

Route::get('/', function () {
    return view('welcome');
});

Route::view('/curricula/import', 'welcome', ['importing' => true])
    ->middleware('can:import-curricula')
    ->name('curricula.import');

Route::view('/curricula/create', 'welcome', ['manualEntry' => true])
    ->middleware('can:import-curricula')
    ->name('curricula.create');
