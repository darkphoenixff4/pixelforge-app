<?php

namespace App\Data;

use Spatie\LaravelData\Data;

class GenerationErrorData extends Data
{
    public function __construct(
        public readonly string $code,
        public readonly string $message,
    ) {}
}
