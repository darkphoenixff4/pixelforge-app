<?php

use App\Aggregates\CreditAccountAggregate;
use App\Aggregates\GenerationAggregate;
use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Models\Generation;
use App\Models\User;
use App\Projectors\GenerationProjector;
use Illuminate\Support\Str;

/**
 * Request a generation for the user the way the Generate button will, and
 * return the aggregate so the test can carry on with it.
 */
function requestGenerationFor(User $user, ?string $generationId = null): GenerationAggregate
{
    return GenerationAggregate::retrieve($generationId ?? (string) Str::uuid7())
        ->request(
            userUuid: $user->uuid,
            prompt: 'A lighthouse on a cliff at dawn, oil painting',
            size: ImageSize::Landscape,
            quality: ImageQuality::High,
            referenceImages: ['https://example.com/style.png'],
            expectedCost: money('0.330050000'),
            maxCost: money('0.373875000'),
        )
        ->persist();
}

beforeEach(function () {
    $this->travelTo('2026-11-04 14:03:12');
    $this->user = User::factory()->create();
});

it('creates a queued generation for the user when it is requested', function () {
    $aggregate = requestGenerationFor($this->user);

    $generation = Generation::findOrFail($aggregate->uuid());

    expect($generation->user_id)->toBe($this->user->id)
        ->and($generation->status)->toBe(GenerationStatus::Queued)
        ->and($generation->prompt)->toBe('A lighthouse on a cliff at dawn, oil painting')
        ->and($generation->size)->toBe(ImageSize::Landscape)
        ->and($generation->quality)->toBe(ImageQuality::High)
        ->and($generation->reference_images)->toBe(['https://example.com/style.png'])
        ->and($generation->expected_cost->toDecimalString())->toBe('0.330050000')
        ->and($generation->max_cost->toDecimalString())->toBe('0.373875000')
        ->and($generation->provider_id)->toBeNull()
        ->and($generation->provider_cost)->toBeNull()
        ->and($generation->user_cost)->toBeNull()
        ->and($generation->created_at->toDateTimeString())->toBe('2026-11-04 14:03:12');
});

it('records the Pixelforge id, the rates and when it was submitted', function () {
    $aggregate = requestGenerationFor($this->user);
    $this->travelTo('2026-11-04 14:03:13');

    $aggregate->submitted(pixelforgeSnapshot('generation-queued'))->persist();

    $generation = Generation::findOrFail($aggregate->uuid());

    expect($generation->provider_id)->toBe('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K')
        ->and($generation->status)->toBe(GenerationStatus::Queued)
        ->and($generation->rates)->toEqual([
            'input_text_tokens' => '5.000000000',
            'input_image_tokens' => '10.000000000',
            'output_tokens' => '40.000000000',
            'reasoning_tokens' => '12.500000000',
        ])
        ->and($generation->submitted_at->toDateTimeString())->toBe('2026-11-04 14:03:13');
});

it('marks a rejected submission as failed with the reason and no cost', function () {
    $aggregate = requestGenerationFor($this->user);
    $this->travelTo('2026-11-04 14:03:14');

    $aggregate->submissionFailed('content_blocked', 'The prompt was blocked.')->persist();

    $generation = Generation::findOrFail($aggregate->uuid());

    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->error_code)->toBe('content_blocked')
        ->and($generation->error_message)->toBe('The prompt was blocked.')
        ->and($generation->completed_at->toDateTimeString())->toBe('2026-11-04 14:03:14')
        ->and($generation->provider_id)->toBeNull()
        ->and($generation->provider_cost)->toBeNull()
        ->and($generation->user_cost)->toBeNull();
});

it('marks the generation as processing', function () {
    $aggregate = requestGenerationFor($this->user);
    $aggregate->submitted(pixelforgeSnapshot('generation-queued'))->persist();

    $aggregate->syncWithProvider(pixelforgeSnapshot('generation-queued', [
        'status' => 'processing',
        'started_at' => '2026-11-04T14:03:13Z',
    ]))->persist();

    $generation = Generation::findOrFail($aggregate->uuid());

    expect($generation->status)->toBe(GenerationStatus::Processing)
        ->and($generation->started_at->toDateTimeString())->toBe('2026-11-04 14:03:13');
});

it('stores the image, usage and both costs when the generation succeeds', function () {
    $aggregate = requestGenerationFor($this->user);
    $aggregate->submitted(pixelforgeSnapshot('generation-queued'))->persist();

    $aggregate->syncWithProvider(pixelforgeSnapshot('generation-succeeded'))->persist();

    $generation = Generation::findOrFail($aggregate->uuid());

    expect($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->provider_cost->toDecimalString())->toBe('0.305510000')
        ->and($generation->user_cost->toDecimalString())->toBe('0.381887500')
        ->and($generation->usage)->toEqual([
            'input_text_tokens' => 12,
            'input_image_tokens' => 765,
            'output_tokens' => 6450,
            'reasoning_tokens' => 3184,
            'total_tokens' => 10411,
        ])
        ->and($generation->image_url)->toStartWith('https://pixelforge.promptedit.dev/images/gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K.png')
        ->and($generation->image_url_expires_at->toDateTimeString())->toBe('2026-11-05 14:03:29')
        ->and($generation->completed_at->toDateTimeString())->toBe('2026-11-04 14:03:29')
        ->and($generation->error_code)->toBeNull();
});

it('stores the error and no cost when the generation fails', function () {
    $aggregate = requestGenerationFor($this->user);
    $aggregate->submitted(pixelforgeSnapshot('generation-queued'))->persist();

    $aggregate->syncWithProvider(pixelforgeSnapshot('generation-failed'))->persist();

    $generation = Generation::findOrFail($aggregate->uuid());

    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->error_code)->toBe('internal_error')
        ->and($generation->error_message)->toStartWith('Something went wrong on our side')
        ->and($generation->completed_at->toDateTimeString())->toBe('2026-11-04 14:03:20')
        ->and($generation->provider_cost)->toBeNull()
        ->and($generation->user_cost)->toBeNull()
        ->and($generation->image_url)->toBeNull();
});

it('fills in the Pixelforge id when the webhook arrives before the POST response', function () {
    $aggregate = requestGenerationFor($this->user);

    $aggregate->syncWithProvider(pixelforgeSnapshot('generation-succeeded'))->persist();

    $generation = Generation::findOrFail($aggregate->uuid());

    expect($generation->provider_id)->toBe('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K')
        ->and($generation->submitted_at)->not->toBeNull()
        ->and($generation->status)->toBe(GenerationStatus::Succeeded);
});

it('only shows the user their own generations', function () {
    $otherUser = User::factory()->create();

    requestGenerationFor($this->user);
    requestGenerationFor($otherUser);

    expect($this->user->generations()->count())->toBe(1)
        ->and($otherUser->generations()->count())->toBe(1);
});

it('rebuilds the same rows on replay, even when credits reference them', function () {
    $aggregate = requestGenerationFor($this->user);
    $aggregate->submitted(pixelforgeSnapshot('generation-queued'))->persist();
    CreditAccountAggregate::retrieve($this->user->uuid)
        ->purchase(money('10.00'))
        ->hold($aggregate->uuid(), money('0.467343750'))
        ->persist();

    $this->artisan('event-sourcing:replay', ['projector' => [GenerationProjector::class], '--force' => true])
        ->assertSuccessful();

    $generation = Generation::findOrFail($aggregate->uuid());

    expect(Generation::count())->toBe(1)
        ->and($generation->provider_id)->toBe('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K')
        ->and($generation->max_cost->toDecimalString())->toBe('0.373875000')
        ->and($generation->creditTransactions()->count())->toBe(1);
});
