<?php

use App\Data\TokenRateData;
use App\Data\TokenUsageData;
use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge\PricingCalculator;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

it('stores money in the database without losing a nanodollar', function () {
    $generation = Generation::factory()->succeeded()->create([
        'provider_cost' => Money::fromDecimalString('0.305510000'),
        'user_cost' => Money::fromDecimalString('0.381887500'),
    ]);

    $reloaded = Generation::findOrFail($generation->id);

    expect($reloaded->provider_cost->toDecimalString())->toBe('0.305510000')
        ->and($reloaded->user_cost->toDecimalString())->toBe('0.381887500');
});

it('stores the smallest possible amount exactly', function () {
    $generation = Generation::factory()->create(['expected_cost' => Money::fromNanodollars(1)]);

    expect(Generation::findOrFail($generation->id)->expected_cost->out())->toBe(1);
});

it('leaves actual costs empty until the generation finishes', function () {
    $generation = Generation::findOrFail(Generation::factory()->processing()->create()->id);

    expect($generation->provider_cost)->toBeNull()
        ->and($generation->user_cost)->toBeNull();
});

it('uses a UUID primary key', function () {
    $generation = Generation::factory()->create();

    expect($generation->id)->toBeString()->toBeUuid()
        ->and($generation->getIncrementing())->toBeFalse();
});

it('casts its columns to the right types', function () {
    $generation = Generation::findOrFail(Generation::factory()->succeeded()->create([
        'reference_images' => ['https://example.com/style.png'],
    ])->id);

    expect($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->size)->toBe(ImageSize::Square)
        ->and($generation->quality)->toBe(ImageQuality::Medium)
        ->and($generation->reference_images)->toBe(['https://example.com/style.png'])
        ->and($generation->usage)->toBeArray()
        ->and($generation->rates)->toBeArray()
        ->and($generation->completed_at)->toBeInstanceOf(CarbonImmutable::class);
});

it('has a succeeded factory state whose costs match its usage and rates', function () {
    $generation = Generation::factory()->succeeded()->create();
    $calculator = new PricingCalculator(markupPercent: 25);

    $providerCost = $calculator->providerCost(
        TokenUsageData::from($generation->usage),
        TokenRateData::from($generation->rates),
    );

    expect($generation->provider_cost->isEqualTo($providerCost))->toBeTrue()
        ->and($generation->user_cost->isEqualTo($calculator->userPrice($providerCost)))->toBeTrue();
});

it('does not bill a failed generation', function () {
    $generation = Generation::factory()->failed()->create();

    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->provider_cost)->toBeNull()
        ->and($generation->user_cost)->toBeNull()
        ->and($generation->error_code)->toBe('generation_failed');
});

it('allows each Pixelforge generation to be linked only once', function () {
    $providerId = 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K';
    Generation::factory()->submitted()->create(['provider_id' => $providerId]);

    Generation::factory()->submitted()->create(['provider_id' => $providerId]);
})->throws(UniqueConstraintViolationException::class);

it('allows many generations that Pixelforge has not accepted yet', function () {
    Generation::factory()->count(2)->create(['provider_id' => null]);

    expect(Generation::whereNull('provider_id')->count())->toBe(2);
});

it('belongs to a user who has many generations', function () {
    $user = User::factory()->create();
    $generation = Generation::factory()->for($user)->create();

    expect($generation->user->is($user))->toBeTrue()
        ->and($user->generations()->pluck('id')->all())->toBe([$generation->id]);
});

it('has many credit transactions', function () {
    $generation = Generation::factory()->create();
    CreditTransaction::factory()->hold($generation)->create();

    expect($generation->creditTransactions)->toHaveCount(1);
});
