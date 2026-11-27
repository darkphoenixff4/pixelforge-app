<?php

namespace App\Data;

use App\Enums\ImageQuality;
use Spatie\LaravelData\Data;

class TokenReasoningData extends Data
{
    public function __construct(
        public readonly TokenReasoningRangeData $low,
        public readonly TokenReasoningRangeData $medium,
        public readonly TokenReasoningRangeData $high,
    ) {}

    public function get(ImageQuality $quality): TokenReasoningRangeData
    {
        return match ($quality) {
            ImageQuality::Low => $this->low,
            ImageQuality::Medium => $this->medium,
            ImageQuality::High => $this->high,
        };
    }
}
