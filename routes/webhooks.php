<?php

use App\Http\Controllers\Webhooks\PixelforgeController;
use Illuminate\Support\Facades\Route;

Route::post('pixelforge', PixelforgeController::class)->name('webhooks.pixelforge');
