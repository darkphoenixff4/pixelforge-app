<?php

namespace App\Data;

use App\Support\Money;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
class TokenRateData extends Data
{
    public function __construct(
        public readonly Money $inputTextTokens,
        public readonly Money $inputImageTokens,
        public readonly Money $outputTokens,
        public readonly Money $reasoningTokens
    ) {}
}
