<?php

namespace App\StorableEvents\Credits;

use Spatie\EventSourcing\StoredEvents\ShouldBeStored;

class CreditsPurchased extends ShouldBeStored
{
    public function __construct(
        public readonly int $amount
    ) {}
}
