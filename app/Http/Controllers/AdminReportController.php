<?php

namespace App\Http\Controllers;

use App\Enums\GenerationStatus;
use App\Exceptions\PixelforgeException;
use App\Http\Resources\AdminReportRowResource;
use App\Models\Generation;
use App\Services\Pixelforge\ApiClient;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class AdminReportController extends Controller
{
    public function index(ApiClient $client): Response
    {
        $since = now()->utc()->subDays(29)->startOfDay();

        $billed = Generation::query()
            ->whereNotNull('provider_cost')
            ->where('completed_at', '>=', $since);

        $generations = (clone $billed)
            ->selectRaw('DATE(completed_at) as day')
            ->addSelect('user_id')
            ->selectRaw('COUNT(user_cost) as generations')
            ->selectRaw('COALESCE(SUM(user_cost), 0) as charged')
            ->selectRaw('SUM(provider_cost) as provider_total')
            ->selectRaw('COALESCE(SUM(user_cost), 0) - SUM(provider_cost) as profit')
            ->groupByRaw('DATE(completed_at)')
            ->groupBy('user_id')
            ->orderByDesc('day')
            ->orderBy('user_id')
            ->with('user:id,name,email')
            ->get();
        $generationTotals = (clone $billed)
            ->selectRaw('COUNT(user_cost) as generations')
            ->selectRaw('COALESCE(SUM(user_cost), 0) as charged')
            ->selectRaw('COALESCE(SUM(provider_cost), 0) as provider_total')
            ->selectRaw('COALESCE(SUM(user_cost), 0) - COALESCE(SUM(provider_cost), 0) as profit')
            ->toBase()->first();

        $ourDaily = (clone $billed)
            ->selectRaw('DATE(completed_at) as day')
            ->selectRaw('SUM(provider_cost) as provider_total')
            ->groupByRaw('DATE(completed_at)')
            ->toBase()
            ->pluck('provider_total', 'day');

        try {
            $usage = Cache::remember("pixelforge.usage.{$since->toDateString()}", 300,
                fn (): array => $client->usage(CarbonImmutable::parse($since), now()->utc()->toImmutable()));
        } catch (PixelforgeException|ConnectionException $e) {
            report($e);
            $usage = null;
        }

        $reconciliation = $usage === null ? null : collect($usage['data'])
            ->map(function (array $day) use ($ourDaily): array {
                $ours = Money::fromDecimalString($ourDaily[$day['date']] ?? '0');
                $theirs = Money::fromDecimalString($day['cost_usd']);

                return [
                    'day' => $day['date'],
                    'ours' => $ours->toDecimalString(),
                    'pixelforge' => $theirs->toDecimalString(),
                    'difference' => $theirs->minus($ours)->toDecimalString(),
                    'matches' => $theirs->isEqualTo($ours),
                ];
            })
            ->sortByDesc('day')->values();
        $unreconciled = Generation::query()
            ->whereNotNull('provider_id')
            ->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->select(['id', 'user_id', 'provider_id', 'status', 'submitted_at', 'started_at'])
            ->orderBy('submitted_at')
            ->with('user:id,name,email')
            ->get();

        return Inertia::render('admin/Index', [
            'generations' => AdminReportRowResource::collection($generations),
            'generationTotals' => $generationTotals,
            'reconciliation' => $reconciliation,
            'unreconciled' => $unreconciled->map(fn (Generation $generation): array => [
                'id' => $generation->id,
                'provider_id' => $generation->provider_id,
                'status' => $generation->status,
                'user' => $generation->user->only(['id', 'name', 'email']),
                'submitted_at' => $generation->submitted_at,
                'started_at' => $generation->started_at,
            ]),
        ]);
    }
}
