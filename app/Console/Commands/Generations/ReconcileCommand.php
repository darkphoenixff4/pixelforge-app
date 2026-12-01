<?php

namespace App\Console\Commands\Generations;

use App\Aggregates\CreditAccountAggregate;
use App\Aggregates\GenerationAggregate;
use App\Enums\CreditTransactionType;
use App\Enums\GenerationStatus;
use App\Exceptions\PixelforgeException;
use App\Jobs\SubmitGenerationJob;
use App\Models\Generation;
use App\Services\Pixelforge\ApiClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;
use Spatie\EventSourcing\AggregateRoots\Exceptions\CouldNotPersistAggregate;

#[Signature('generations:reconcile')]
#[Description('Catches what webhooks and queued jobs missed: applies Pixelforge\'s current state to accepted generations unchanged for 2 minutes, fails generations that never reached Pixelforge after 15 minutes, and settles the credits of finished generations still unsettled after 5 minutes.')]
class ReconcileCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(ApiClient $apiClient): void
    {
        $this->syncAcceptedGenerations($apiClient);
        $this->failAbandonedGenerations();
        $this->settleFinishedGenerations();
    }

    /**
     * Ask Pixelforge about generations it accepted that haven't changed for 2 minutes, in
     * case their webhooks never arrived.
     */
    private function syncAcceptedGenerations(ApiClient $apiClient): void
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

    /**
     * Fail generations that never reached Pixelforge after 15 minutes (longer than the
     * submit job's 10 minutes of retries), in case the job was lost, so their credit
     * isn't held forever.
     */
    private function failAbandonedGenerations(): void
    {
        $abandoned = Generation::query()
            ->where('status', GenerationStatus::Queued)
            ->whereNull('provider_id')
            ->where('created_at', '<=', now()->subMinutes(15))
            ->lazyById();
        $count = 0;
        foreach ($abandoned as $generation) {
            try {
                GenerationAggregate::retrieve($generation->id)
                    ->submissionFailed('submission_failed', SubmitGenerationJob::GAVE_UP_MESSAGE)
                    ->persist();
                $count++;
            } catch (CouldNotPersistAggregate $e) {
                Log::warning("Couldn't give up on generation {$generation->id}: {$e->getMessage()}");
            }
        }
        $this->info("Gave up on {$count} generations that never reached Pixelforge.");
    }

    /**
     * Settle finished generations whose credits the queued settle-credits reactor never
     * settled, 5 minutes after the outcome was recorded.
     */
    private function settleFinishedGenerations(): void
    {
        $unsettled = Generation::query()
            ->whereIn('status', [GenerationStatus::Succeeded, GenerationStatus::Failed])
            ->where('updated_at', '<=', now()->subMinutes(5))
            ->whereHas('creditTransactions', fn ($query) => $query->where('type', CreditTransactionType::Hold))
            ->whereDoesntHave('creditTransactions', fn ($query) => $query->where('type', CreditTransactionType::Release))
            ->with('user:id,uuid')
            ->lazyById();
        $count = 0;
        foreach ($unsettled as $generation) {
            try {
                $account = CreditAccountAggregate::retrieve($generation->user->uuid);

                $generation->status === GenerationStatus::Succeeded
                    ? $account->charge($generation->id, $generation->user_cost)
                    : $account->release($generation->id);

                $account->persist();
                $count++;
            } catch (CouldNotPersistAggregate $e) {
                Log::warning("Couldn't settle the credits of generation {$generation->id}: {$e->getMessage()}");
            }
        }
        $this->info("Settled {$count} generations whose credits were never settled.");
    }
}
