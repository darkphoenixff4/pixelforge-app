<?php

namespace App\StorableEvents\Generations;

use Carbon\CarbonImmutable;
use Spatie\EventSourcing\StoredEvents\ShouldBeStored;

/**
 * Pixelforge finished and billed a generation we had already given up on (a submit
 * that timed out after Pixelforge accepted it). The user was told it failed and isn't
 * charged; we record Pixelforge's cost so our books still match GET /v1/usage.
 */
class GenerationCostAbsorbed extends ShouldBeStored
{
    /**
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
