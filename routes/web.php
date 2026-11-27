<?php

use App\Http\Controllers\CreditController;
use App\Http\Controllers\EstimateGenerationController;
use App\Http\Controllers\GenerationController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::controller(GenerationController::class)->name('generations.')->group(function () {
        Route::get('generate', 'create')->name('create');
        Route::post('generations', 'store')->name('store');
        Route::get('generations', 'index')->name('index');
    });
    Route::get('generations/estimate', EstimateGenerationController::class)->name('generations.estimate');
    Route::controller(CreditController::class)->name('credits.')->group(function () {
        Route::get('credits', 'index')->name('index');
        Route::post('credits', 'store')->name('store');
    });
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
