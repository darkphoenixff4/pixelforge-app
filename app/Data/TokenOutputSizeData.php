<?php

namespace App\Data;

use App\Enums\ImageSize;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;

class TokenOutputSizeData extends Data
{
    public function __construct(
        #[MapInputName('1024x1024')]
        public readonly int $square,
        #[MapInputName('1536x1024')]
        public readonly int $landscape,
        #[MapInputName('1024x1536')]
        public readonly int $portrait,
    ) {}

    public function get(ImageSize $size): int
    {
        return match ($size) {
            ImageSize::Square => $this->square,
            ImageSize::Landscape => $this->landscape,
            ImageSize::Portrait => $this->portrait,
        };
    }
}
