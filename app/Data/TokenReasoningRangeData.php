<?php

namespace App\Data;

use Brick\Math\BigDecimal;
use Spatie\LaravelData\Data;

class TokenReasoningRangeData extends Data
{
    public function __construct(
        public readonly BigDecimal $min,
        public readonly BigDecimal $max,
    ) {}
}
