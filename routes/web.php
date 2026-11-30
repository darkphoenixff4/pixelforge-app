<?php

use App\Http\Controllers\AdminReportController;
use App\Http\Controllers\CreditController;
use App\Http\Controllers\EstimateGenerationController;
use App\Http\Controllers\GenerationController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/generate')->name('home');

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
    Route::controller(AdminReportController::class)->prefix('admin')->middleware('can:view-admin-report')->name('admin.')->group(function () {
        Route::get('reports', 'index')->name('index');
    });
});

require __DIR__.'/settings.php';
