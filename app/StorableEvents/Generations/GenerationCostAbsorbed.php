<?php

namespace App\StorableEvents\Generations;

use Carbon\CarbonImmutable;
use Spatie\EventSourcing\StoredEvents\ShouldBeStored;

class GenerationCostAbsorbed extends ShouldBeStored
{
    /**
     * Recorded when the app side marked a generation as failed, but Pixelforge then sends a succeeded event.  The user
     * cannot be billed in this case, so this records the cost we need to absorb due to this error.
     *
     * @param  array<string, int>  $usage
     * @param  array<string, string>  $rates
     */
    public function __construct(
        public readonly string $providerId,
        public readonly array $usage,
        public readonly array $rates,
        public readonly int $providerCost,
        public readonly CarbonImmutable $completedAt
    ) {}
}
