<?php

namespace App\Aggregates;

use App\Data\GenerationData;
use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Services\Pixelforge\PricingCalculator;
use App\StorableEvents\Generations\GenerationCostAbsorbed;
use App\StorableEvents\Generations\GenerationFailed;
use App\StorableEvents\Generations\GenerationRequested;
use App\StorableEvents\Generations\GenerationStartedProcessing;
use App\StorableEvents\Generations\GenerationSubmissionDelayed;
use App\StorableEvents\Generations\GenerationSubmissionFailed;
use App\StorableEvents\Generations\GenerationSubmitted;
use App\StorableEvents\Generations\GenerationSucceeded;
use App\Support\Money;
use Spatie\EventSourcing\AggregateRoots\AggregateRoot;

class GenerationAggregate extends AggregateRoot
{
    private PricingCalculator $pricingCalculator;

    private ?string $providerId = null;

    private ?GenerationStatus $status = null;

    private bool $submissionFailed = false;

    private bool $costAbsorbed = false;

    public function __construct(PricingCalculator $pricingCalculator)
    {
        $this->pricingCalculator = $pricingCalculator;
    }

    protected function applyGenerationRequested(GenerationRequested $event): void
    {
        $this->status = GenerationStatus::Queued;
    }

    protected function applyGenerationSubmitted(GenerationSubmitted $event): void
    {
        $this->providerId = $event->providerId;
    }

    protected function applyGenerationSubmissionFailed(GenerationSubmissionFailed $event): void
    {
        $this->submissionFailed = true;
    }

    protected function applyGenerationStartedProcessing(GenerationStartedProcessing $event): void
    {
        $this->status = GenerationStatus::Processing;
    }

    protected function applyGenerationSucceeded(GenerationSucceeded $event): void
    {
        $this->status = GenerationStatus::Succeeded;
    }

    protected function applyGenerationFailed(GenerationFailed $event): void
    {
        $this->status = GenerationStatus::Failed;
    }

    protected function applyGenerationCostAbsorbed(GenerationCostAbsorbed $event): void
    {
        $this->costAbsorbed = true;
    }

    protected function cannotRecordSubmissionOutcome(): bool
    {
        return $this->status === null || $this->providerId !== null || $this->submissionFailed;
    }

    protected function canRecordSubmissionOutcome(): bool
    {
        return ! $this->cannotRecordSubmissionOutcome();
    }

    protected function getRank(GenerationStatus $status): int
    {
        return match ($status) {
            GenerationStatus::Queued => 0,
            GenerationStatus::Processing => 1,
            GenerationStatus::Succeeded, GenerationStatus::Failed => 2,
        };
    }

    /**
     * @param  list<string>  $referenceImages
     * @return $this
     */
    public function request(
        string $userUuid,
        string $prompt,
        ImageSize $size,
        ImageQuality $quality,
        array $referenceImages,
        Money $expectedCost,
        Money $maxCost
    ): self {
        if ($this->status !== null) {
            return $this;
        }
        $this->recordThat(
            new GenerationRequested(
                $userUuid,
                $prompt,
                $size->value,
                $quality->value,
                $referenceImages,
                $expectedCost->out(),
                $maxCost->out()
            )
        );

        return $this;
    }

    public function submitted(GenerationData $snapshot): self
    {
        if ($this->cannotRecordSubmissionOutcome()) {
            return $this;
        }
        $this->recordThat(
            new GenerationSubmitted(
                $snapshot->id,
                $snapshot->rates->toArray()
            )
        );

        return $this;
    }

    public function submissionFailed(string $code, string $message): self
    {
        if ($this->cannotRecordSubmissionOutcome()) {
            return $this;
        }
        $this->recordThat(
            new GenerationSubmissionFailed(
                $code,
                $message
            )
        );

        return $this;
    }

    public function submissionDelayed(string $code): self
    {
        if ($this->cannotRecordSubmissionOutcome()) {
            return $this;
        }
        $this->recordThat(
            new GenerationSubmissionDelayed(
                $code
            )
        );

        return $this;
    }

    public function syncWithProvider(GenerationData $snapshot): self
    {
        if ($this->status === null) {
            return $this;
        }
        if ($this->submissionFailed) {
            return $this->absorbLateCost($snapshot);
        }
        if ($this->status->isTerminal()) {
            return $this;
        }
        if ($this->providerId === null) {
            $this->submitted($snapshot);
        } elseif ($this->providerId !== $snapshot->id) {
            return $this;
        }
        $rank = $this->getRank($snapshot->status);
        if ($rank <= $this->getRank($this->status)) {
            return $this;
        }
        switch ($snapshot->status) {
            case GenerationStatus::Processing:
                $this->recordThat(new GenerationStartedProcessing($snapshot->startedAt));
                break;
            case GenerationStatus::Succeeded:
                $providerCost = $this->pricingCalculator->providerCost($snapshot->usage, $snapshot->rates);
                $userPrice = $this->pricingCalculator->userPrice($providerCost);
                $this->recordThat(
                    new GenerationSucceeded(
                        $snapshot->usage->toArray(),
                        $snapshot->rates->toArray(),
                        $providerCost->out(),
                        $userPrice->out(),
                        $snapshot->imageUrl,
                        $snapshot->imageUrlExpiresAt,
                        $snapshot->completedAt
                    )
                );
                break;
            case GenerationStatus::Failed:
                $this->recordThat(
                    new GenerationFailed(
                        $snapshot->error->code,
                        $snapshot->error->message,
                        $snapshot->completedAt
                    )
                );
                break;
            default:
                break;
        }

        return $this;
    }

    private function absorbLateCost(GenerationData $snapshot): self
    {
        if ($this->costAbsorbed) {
            return $this;
        }
        if ($snapshot->status !== GenerationStatus::Succeeded) {
            return $this;
        }

        $providerCost = $this->pricingCalculator->providerCost($snapshot->usage, $snapshot->rates);
        $this->recordThat(
            new GenerationCostAbsorbed(
                $snapshot->id,
                $snapshot->usage->toArray(),
                $snapshot->rates->toArray(),
                $providerCost->out(),
                $snapshot->completedAt
            )
        );

        return $this;
    }
}
