<?php

namespace App\Data;

use Spatie\LaravelData\Data;

class PricingData extends Data
{
    public function __construct(
        public readonly string $object,
        public readonly string $currency,
        public readonly string $unit,
        public readonly TokenRateData $rates,
        public readonly TokenData $tokens
    ) {}
}
