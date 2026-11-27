<?php

namespace App\Console\Commands\Generations;

use App\Aggregates\GenerationAggregate;
use App\Enums\GenerationStatus;
use App\Exceptions\PixelforgeException;
use App\Models\Generation;
use App\Services\Pixelforge\ApiClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;
use Spatie\EventSourcing\AggregateRoots\Exceptions\CouldNotPersistAggregate;

#[Signature('generations:reconcile')]
#[Description('Asks Pixelforge for the current state of any generation that\'s been waiting more than 2 minutes and applies it, just in case.')]
class ReconcileCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(ApiClient $apiClient): void
    {
        $waitingGenerations = Generation::query()
            ->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->whereNotNull('provider_id')
            ->where('updated_at', '<=', now()->subMinutes(2))
            ->lazyById();
        $count = 0;
        foreach ($waitingGenerations as $generation) {
            $count++;
            try {
                $snapshot = $apiClient->getGeneration($generation->provider_id);
                GenerationAggregate::retrieve($generation->id)
                    ->syncWithProvider($snapshot)
                    ->persist();
            } catch (CouldNotPersistAggregate|PixelforgeException|ConnectionException $e) {
                Log::warning("Couldn't reconcile generation {$generation->id}: {$e->getMessage()}");

                continue;
            }
        }
        $this->info("Checked {$count} generations.");
    }
}
