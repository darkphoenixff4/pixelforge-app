<?php

namespace App\StorableEvents\Generations;

use Spatie\EventSourcing\StoredEvents\ShouldBeStored;

class GenerationSubmissionDelayed extends ShouldBeStored
{
    public function __construct(
        public readonly string $code
    ) {}
}
