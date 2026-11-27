<?php

namespace App\StorableEvents\Generations;

use Spatie\EventSourcing\StoredEvents\ShouldBeStored;

class GenerationRequested extends ShouldBeStored
{
    /**
     * @param  list<string>  $referenceImages
     */
    public function __construct(
        public readonly string $userUuid,
        public readonly string $prompt,
        public readonly string $size,
        public readonly string $quality,
        public readonly array $referenceImages,
        public readonly int $expectedCost,
        public readonly int $maxCost
    ) {}
}
