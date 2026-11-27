<?php

namespace App\StorableEvents\Generations;

use Spatie\EventSourcing\StoredEvents\ShouldBeStored;

class GenerationSubmitted extends ShouldBeStored
{
    /**
     * @param  array<string, string>  $rates
     */
    public function __construct(
        public readonly string $providerId,
        public readonly array $rates
    ) {}
}
