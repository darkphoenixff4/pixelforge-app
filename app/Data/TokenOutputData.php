<?php

namespace App\Data;

use App\Enums\ImageQuality;
use Spatie\LaravelData\Data;

class TokenOutputData extends Data
{
    public function __construct(
        public readonly TokenOutputSizeData $low,
        public readonly TokenOutputSizeData $medium,
        public readonly TokenOutputSizeData $high,
    ) {}

    public function get(ImageQuality $quality): TokenOutputSizeData
    {
        return match ($quality) {
            ImageQuality::Low => $this->low,
            ImageQuality::Medium => $this->medium,
            ImageQuality::High => $this->high,
        };
    }
}
