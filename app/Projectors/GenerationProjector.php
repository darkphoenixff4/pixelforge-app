<?php

namespace App\Projectors;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use App\StorableEvents\Generations\GenerationCostAbsorbed;
use App\StorableEvents\Generations\GenerationFailed;
use App\StorableEvents\Generations\GenerationRequested;
use App\StorableEvents\Generations\GenerationStartedProcessing;
use App\StorableEvents\Generations\GenerationSubmissionDelayed;
use App\StorableEvents\Generations\GenerationSubmissionFailed;
use App\StorableEvents\Generations\GenerationSubmitted;
use App\StorableEvents\Generations\GenerationSucceeded;
use Spatie\EventSourcing\EventHandlers\Projectors\Projector;

class GenerationProjector extends Projector
{
    public function onGenerationRequested(GenerationRequested $event): void
    {
        $user = User::where('uuid', $event->userUuid)->firstOrFail();

        Generation::updateOrCreate([
            'id' => $event->aggregateRootUuid(),
        ], [
            'user_id' => $user->id,
            'prompt' => $event->prompt,
            'size' => $event->size,
            'quality' => $event->quality,
            'reference_images' => $event->referenceImages,
            'expected_cost' => money($event->expectedCost),
            'max_cost' => money($event->maxCost),
            'status' => GenerationStatus::Queued,
            'submission_retries' => 0,
            'submission_delay_code' => null,
            'created_at' => $event->createdAt(),
        ]);
    }

    public function onGenerationSubmitted(GenerationSubmitted $event): void
    {
        Generation::findOrFail($event->aggregateRootUuid())->update([
            'provider_id' => $event->providerId,
            'rates' => $event->rates,
            'submitted_at' => $event->createdAt(),
        ]);
    }

    public function onGenerationSubmissionDelayed(GenerationSubmissionDelayed $event): void
    {
        $generation = Generation::findOrFail($event->aggregateRootUuid());
        $generation->update([
            'submission_retries' => $generation->submission_retries + 1,
            'submission_delay_code' => $event->code,
        ]);
    }

    public function onGenerationSubmissionFailed(GenerationSubmissionFailed $event): void
    {
        Generation::findOrFail($event->aggregateRootUuid())->update([
            'status' => GenerationStatus::Failed,
            'error_code' => $event->code,
            'error_message' => $event->message,
            'completed_at' => $event->createdAt(),
        ]);
    }

    public function onGenerationCostAbsorbed(GenerationCostAbsorbed $event): void
    {
        Generation::findOrFail($event->aggregateRootUuid())->update([
            'provider_id' => $event->providerId,
            'usage' => $event->usage,
            'rates' => $event->rates,
            'provider_cost' => money($event->providerCost),
            'completed_at' => $event->completedAt,
        ]);
    }

    public function onGenerationStartedProcessing(GenerationStartedProcessing $event): void
    {
        Generation::findOrFail($event->aggregateRootUuid())->update([
            'status' => GenerationStatus::Processing,
            'started_at' => $event->startedAt,
        ]);
    }

    public function onGenerationSucceeded(GenerationSucceeded $event): void
    {
        Generation::findOrFail($event->aggregateRootUuid())->update([
            'status' => GenerationStatus::Succeeded,
            'usage' => $event->usage,
            'rates' => $event->rates,
            'provider_cost' => money($event->providerCost),
            'user_cost' => money($event->userCost),
            'image_url' => $event->imageUrl,
            'image_url_expires_at' => $event->imageUrlExpiresAt,
            'completed_at' => $event->completedAt,
        ]);
    }

    public function onGenerationFailed(GenerationFailed $event): void
    {
        Generation::findOrFail($event->aggregateRootUuid())->update([
            'status' => GenerationStatus::Failed,
            'error_code' => $event->code,
            'error_message' => $event->message,
            'completed_at' => $event->completedAt,
        ]);
    }
}
