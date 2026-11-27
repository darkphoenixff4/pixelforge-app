<?php

namespace App\Jobs;

use App\Aggregates\GenerationAggregate;
use App\Data\WebhookEventData;
use App\Models\Generation;
use App\Models\WebhookDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessPixelforgeWebhookJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $eventId
    ) {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $delivery = WebhookDelivery::findOrFail($this->eventId);
        $event = WebhookEventData::from($delivery->payload);
        $generationId = $event->generation->metadata['generation_id'] ?? null;
        if ($generationId === null || Generation::whereKey($generationId)->doesntExist()) {
            $delivery->fill([
                'failed_at' => now(),
                'error' => 'Generation not found',
            ])->save();

            return;
        }
        GenerationAggregate::retrieve($generationId)
            ->syncWithProvider($event->generation)
            ->persist();
        $delivery->fill([
            'processed_at' => now(),
        ])->save();
    }
}
