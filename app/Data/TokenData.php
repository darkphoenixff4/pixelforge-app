<?php

namespace App\Data;

use Brick\Math\BigDecimal;
use Spatie\LaravelData\Data;

class TokenData extends Data
{
    public function __construct(
        public readonly int $charactersPerTextToken,
        public readonly BigDecimal $textTokenVariance,
        public readonly int $perReferenceImage,
        public readonly TokenOutputData $output,
        public readonly TokenReasoningData $reasoning
    ) {}
}
