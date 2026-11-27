<?php

namespace App\Data;

use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

class GenerationData extends Data
{
    /**
     * @param  array<string>  $referenceImages
     * @param  array<string>  $metadata
     */
    public function __construct(
        public readonly string $id,
        public readonly GenerationStatus $status,
        public readonly string $prompt,
        public readonly ImageSize $size,
        public readonly ImageQuality $quality,
        public readonly array $referenceImages,
        public readonly array $metadata,
        public readonly ?string $imageUrl,
        public readonly ?CarbonImmutable $imageUrlExpiresAt,
        public readonly ?TokenUsageData $usage,
        public readonly TokenRateData $rates,
        public readonly ?GenerationErrorData $error,
        public readonly CarbonImmutable $createdAt,
        public readonly ?CarbonImmutable $startedAt,
        public readonly ?CarbonImmutable $completedAt
    ) {}

    /**
     * Pixelforge always sends these keys, but as an empty list/object when nothing
     * was given. The inferred "required" rule would reject an empty array.
     *
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'reference_images' => ['present', 'array'],
            'reference_images.*' => ['string', 'url'],
            'metadata' => ['present', 'array'],
            'metadata.*' => ['string'],
        ];
    }
}
