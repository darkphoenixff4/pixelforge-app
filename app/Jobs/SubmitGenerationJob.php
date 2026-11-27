<?php

namespace App\Jobs;

use App\Aggregates\GenerationAggregate;
use App\Enums\GenerationStatus;
use App\Exceptions\PixelforgeException;
use App\Models\Generation;
use App\Services\Pixelforge\ApiClient;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Throwable;

class SubmitGenerationJob implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(public readonly string $generationId)
    {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(
        ApiClient $apiClient,
    ): void {
        $generation = Generation::findOrFail($this->generationId);
        if ($generation->status === GenerationStatus::Failed || $generation->provider_id !== null) {
            return;
        }

        try {
            $generationData = $apiClient->createGeneration(
                prompt: $generation->prompt,
                size: $generation->size,
                quality: $generation->quality,
                referenceImages: $generation->reference_images,
                generationId: $this->generationId
            );
        } catch (PixelforgeException $exception) {
            if ($exception->isRetryable()) {
                $this->release(($exception->retryAfter ?? 5) * $this->attempts());
            } else {
                report($exception);
                GenerationAggregate::retrieve($this->generationId)
                    ->submissionFailed($exception->apiCode, $exception->getUserFacingMessage())
                    ->persist();
            }

            return;
        } catch (ConnectionException $exception) {
            $this->release(5 * $this->attempts());

            return;
        }

        GenerationAggregate::retrieve($this->generationId)
            ->submitted($generationData)
            ->persist();
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(10);
    }

    public function failed(Throwable $exception): void
    {
        $aggregate = GenerationAggregate::retrieve($this->generationId);
        report($exception);
        if ($exception instanceof PixelforgeException) {
            $aggregate->submissionFailed($exception->apiCode, $exception->getUserFacingMessage());
        } else {
            $aggregate->submissionFailed('submission_failed', 'Pixelforge couldn\'t be reached, so your credits have been returned');
        }
        $aggregate->persist();
    }
}
