<?php

namespace App\StorableEvents\Credits;

use Spatie\EventSourcing\StoredEvents\ShouldBeStored;

class HeldCreditsCharged extends ShouldBeStored
{
    public function __construct(
        public readonly string $generationId,
        public readonly int $amount
    ) {}
}
