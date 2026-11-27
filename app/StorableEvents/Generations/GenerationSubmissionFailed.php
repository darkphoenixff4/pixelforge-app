<?php

namespace App\StorableEvents\Generations;

use Spatie\EventSourcing\StoredEvents\ShouldBeStored;

class GenerationSubmissionFailed extends ShouldBeStored
{
    public function __construct(
        public readonly string $code,
        public readonly string $message,
    ) {}
}
