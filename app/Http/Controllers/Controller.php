<?php

namespace App\Http\Controllers;

use App\Enums\ToastType;
use Inertia\Inertia;

abstract class Controller
{
    /**
     * Flash a toast notification for the next page.
     */
    protected function toast(string $message, ToastType $type = ToastType::Success): void
    {
        Inertia::flash('toast', ['type' => $type->value, 'message' => $message]);
    }
}
