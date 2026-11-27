<?php

namespace App\Data;

use App\Enums\WebhookType;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;

class WebhookEventData extends Data
{
    public function __construct(
        public readonly string $id,
        public readonly WebhookType $type,
        public readonly CarbonImmutable $createdAt,
        #[MapInputName('data.object')]
        public readonly GenerationData $generation
    ) {}
}
