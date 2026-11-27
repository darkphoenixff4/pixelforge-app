<?php

namespace App\Data;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
class TokenUsageData extends Data
{
    public function __construct(
        public readonly int $inputTextTokens,
        public readonly int $inputImageTokens,
        public readonly int $outputTokens,
        public readonly int $reasoningTokens,
        public readonly int $totalTokens
    ) {}
}
