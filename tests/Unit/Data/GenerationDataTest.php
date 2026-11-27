<?php

use App\Data\GenerationData;
use App\Data\GenerationErrorData;
use App\Data\TokenRateData;
use App\Data\TokenUsageData;
use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

it('reads a queued generation as returned by the create endpoint', function () {
    $generation = GenerationData::from(pixelforgeFixture('generation-queued'));

    expect($generation->id)->toBe('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K')
        ->and($generation->status)->toBe(GenerationStatus::Queued)
        ->and($generation->prompt)->toBe('A lighthouse on a cliff at dawn, oil painting')
        ->and($generation->size)->toBe(ImageSize::Landscape)
        ->and($generation->quality)->toBe(ImageQuality::High)
        ->and($generation->referenceImages)->toBe(['https://example.com/style.png'])
        ->and($generation->metadata)->toBe(['order_id' => '1042'])
        ->and($generation->imageUrl)->toBeNull()
        ->and($generation->imageUrlExpiresAt)->toBeNull()
        ->and($generation->usage)->toBeNull()
        ->and($generation->error)->toBeNull()
        ->and($generation->startedAt)->toBeNull()
        ->and($generation->completedAt)->toBeNull();
});

it('reads the rates even while the generation is queued', function () {
    $generation = GenerationData::from(pixelforgeFixture('generation-queued'));

    expect($generation->rates)->toBeInstanceOf(TokenRateData::class)
        ->and($generation->rates->reasoningTokens->toDecimalString())->toBe('12.500000000');
});

it('reads a succeeded generation with its usage and image', function () {
    $generation = GenerationData::from(pixelforgeFixture('generation-succeeded'));

    expect($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->usage)->toBeInstanceOf(TokenUsageData::class)
        ->and($generation->usage->reasoningTokens)->toBe(3184)
        ->and($generation->imageUrl)->toStartWith('https://pixelforge.promptedit.dev/images/gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K.png')
        ->and($generation->error)->toBeNull();
});

it('reads every timestamp as UTC', function () {
    $generation = GenerationData::from(pixelforgeFixture('generation-succeeded'));

    expect($generation->createdAt)->toBeInstanceOf(DateTimeInterface::class)
        ->and($generation->createdAt->getTimestamp())->toBe(strtotime('2026-11-04T14:03:11Z'))
        ->and($generation->startedAt->getTimestamp())->toBe(strtotime('2026-11-04T14:03:13Z'))
        ->and($generation->completedAt->getTimestamp())->toBe(strtotime('2026-11-04T14:03:29Z'))
        ->and($generation->imageUrlExpiresAt->getTimestamp())->toBe(strtotime('2026-11-05T14:03:29Z'));
});

it('reads a failed generation with its error and no usage', function () {
    $generation = GenerationData::from(pixelforgeFixture('generation-failed'));

    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->usage)->toBeNull()
        ->and($generation->imageUrl)->toBeNull()
        ->and($generation->error)->toBeInstanceOf(GenerationErrorData::class)
        ->and($generation->error->code)->toBe('internal_error')
        ->and($generation->error->message)->toContain('You were not charged')
        ->and($generation->referenceImages)->toBe([])
        ->and($generation->metadata)->toBe([]);
});

it('ignores fields it does not know about', function () {
    $payload = [...pixelforgeFixture('generation-succeeded'), 'seed' => 12345];

    expect(GenerationData::from($payload)->id)->toBe('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K');
});

it('rejects a payload missing a required field', function (string $field) {
    $payload = pixelforgeFixture('generation-succeeded');
    unset($payload[$field]);

    GenerationData::from($payload);
})->throws(ValidationException::class)->with(['id', 'status', 'rates', 'created_at', 'reference_images', 'metadata']);

it('rejects values outside the documented options', function (string $field, mixed $value) {
    $payload = [...pixelforgeFixture('generation-succeeded'), $field => $value];

    GenerationData::from($payload);
})->throws(ValidationException::class)->with([
    'unknown status' => ['status', 'exploded'],
    'unknown size' => ['size', '512x512'],
    'unknown quality' => ['quality', 'ultra'],
    'reference image that is not a URL' => ['reference_images', ['not a url']],
    'metadata value that is not a string' => ['metadata', ['key' => ['nested']]],
]);
