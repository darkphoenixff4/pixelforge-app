<?php

namespace App\StorableEvents\Generations;

use Carbon\CarbonImmutable;
use Spatie\EventSourcing\StoredEvents\ShouldBeStored;

class GenerationStartedProcessing extends ShouldBeStored
{
    public function __construct(
        public readonly CarbonImmutable $startedAt
    ) {}
}
