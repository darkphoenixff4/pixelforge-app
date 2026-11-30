<?php

namespace App\Http\Middleware;

use App\Enums\ToastType;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $this->toastSessionStatus($request);

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'availableCredits' => $request->user()?->creditAccount()->first()?->available->toDecimalString() ?? '0.000000000',
        ];
    }

    /**
     * Show the status messages Fortify flashes (password reset, reset link sent) as toasts.
     */
    protected function toastSessionStatus(Request $request): void
    {
        $status = $request->session()->get('status');

        if (is_string($status) && $status !== '') {
            Inertia::flash('toast', ['type' => ToastType::Success->value, 'message' => $status]);
        }
    }
}
