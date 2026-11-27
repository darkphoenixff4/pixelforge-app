<?php

namespace App\StorableEvents\Generations;

use Carbon\CarbonImmutable;
use Spatie\EventSourcing\StoredEvents\ShouldBeStored;

class GenerationFailed extends ShouldBeStored
{
    public function __construct(
        public readonly string $code,
        public readonly string $message,
        public readonly CarbonImmutable $completedAt
    ) {}
}
