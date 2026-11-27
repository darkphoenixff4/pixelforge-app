<?php

namespace App\StorableEvents\Generations;

use Carbon\CarbonImmutable;
use Spatie\EventSourcing\StoredEvents\ShouldBeStored;

class GenerationSucceeded extends ShouldBeStored
{
    /**
     * @param  array<string, int>  $usage
     * @param  array<string, string>  $rates
     */
    public function __construct(
        public readonly array $usage,
        public readonly array $rates,
        public readonly int $providerCost,
        public readonly int $userCost,
        public readonly string $imageUrl,
        public readonly CarbonImmutable $imageUrlExpiresAt,
        public readonly CarbonImmutable $completedAt
    ) {}
}
