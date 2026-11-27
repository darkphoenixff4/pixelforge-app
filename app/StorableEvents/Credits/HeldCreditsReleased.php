<?php

namespace App\StorableEvents\Credits;

use Spatie\EventSourcing\StoredEvents\ShouldBeStored;

class HeldCreditsReleased extends ShouldBeStored
{
    public function __construct(
        public readonly string $generationId,
        public readonly int $amount
    ) {}
}
