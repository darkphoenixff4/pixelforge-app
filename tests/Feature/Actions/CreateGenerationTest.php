<?php

use App\Actions\CreateGeneration;
use App\Aggregates\CreditAccountAggregate;
use App\Enums\CreditTransactionType;
use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Exceptions\InsufficientCredits;
use App\Jobs\SubmitGenerationJob;
use App\Models\CreditAccount;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/*
 * Prices come from the pricing fixture through PricingCalculator, plus the 25% markup.
 * "A lighthouse on a cliff at dawn, oil painting" (45 characters), 1536x1024, high,
 * one reference image: expected $0.40245, at most $0.45715.
 */

function createLighthouseGeneration(User $user): Generation
{
    return app(CreateGeneration::class)->handle(
        user: $user,
        prompt: 'A lighthouse on a cliff at dawn, oil painting',
        size: ImageSize::Landscape,
        quality: ImageQuality::High,
        referenceImages: ['https://example.com/style.png'],
    );
}

function buyCredits(User $user, string $amount): void
{
    CreditAccountAggregate::retrieve($user->uuid)->purchase(money($amount))->persist();
}

beforeEach(function () {
    Http::preventStrayRequests();
    $this->pricing = pixelforgeFixture('pricing');
    Http::fake(['*/pricing' => fn () => Http::response($this->pricing)]);
    Queue::fake([SubmitGenerationJob::class]);

    $this->user = User::factory()->create();
});

it('records a queued generation with the estimated and maximum price', function () {
    buyCredits($this->user, '10.00');

    $generation = createLighthouseGeneration($this->user)->fresh();

    expect($generation->user_id)->toBe($this->user->id)
        ->and($generation->status)->toBe(GenerationStatus::Queued)
        ->and($generation->prompt)->toBe('A lighthouse on a cliff at dawn, oil painting')
        ->and($generation->size)->toBe(ImageSize::Landscape)
        ->and($generation->quality)->toBe(ImageQuality::High)
        ->and($generation->reference_images)->toBe(['https://example.com/style.png'])
        ->and($generation->expected_cost->toDecimalString())->toBe('0.402450000')
        ->and($generation->max_cost->toDecimalString())->toBe('0.457150000')
        ->and($generation->provider_id)->toBeNull();
});

it('holds the maximum price so the user cannot overspend', function () {
    buyCredits($this->user, '10.00');

    $generation = createLighthouseGeneration($this->user);

    $account = CreditAccount::findOrFail($this->user->id);
    $hold = $generation->creditTransactions()->sole();

    expect($account->held->toDecimalString())->toBe('0.457150000')
        ->and($account->balance->toDecimalString())->toBe('10.000000000')
        ->and($hold->type)->toBe(CreditTransactionType::Hold)
        ->and($hold->amount->toDecimalString())->toBe('-0.457150000');
});

it('queues the generation to be sent to Pixelforge', function () {
    buyCredits($this->user, '10.00');

    $generation = createLighthouseGeneration($this->user);

    Queue::assertPushed(SubmitGenerationJob::class, fn (SubmitGenerationJob $job) => $job->generationId === $generation->id);
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/generations'));
});

it('allows a generation that costs exactly what the user has left', function () {
    buyCredits($this->user, '0.457150000');

    createLighthouseGeneration($this->user);

    expect(CreditAccount::findOrFail($this->user->id)->held->toDecimalString())->toBe('0.457150000');
    Queue::assertPushed(SubmitGenerationJob::class);
});

it('refuses a generation the user cannot afford and creates nothing', function () {
    buyCredits($this->user, '0.457149999');

    expect(fn () => createLighthouseGeneration($this->user))->toThrow(InsufficientCredits::class);

    expect(Generation::count())->toBe(0)
        ->and(CreditAccount::findOrFail($this->user->id)->held->toDecimalString())->toBe('0.000000000');
    Queue::assertNothingPushed();
});

it('counts credits held by unfinished generations as spent', function () {
    buyCredits($this->user, '0.800000000');
    createLighthouseGeneration($this->user);

    expect(fn () => createLighthouseGeneration($this->user))->toThrow(InsufficientCredits::class);

    expect(Generation::count())->toBe(1);
    Queue::assertPushed(SubmitGenerationJob::class, 1);
});

it('refuses a user who has never bought credits', function () {
    expect(fn () => createLighthouseGeneration($this->user))->toThrow(InsufficientCredits::class);

    expect(Generation::count())->toBe(0);
    Queue::assertNothingPushed();
});

it('prices the generation with the current Pixelforge rates', function () {
    $this->pricing['rates']['output_tokens'] = '80.00';
    buyCredits($this->user, '10.00');

    $generation = createLighthouseGeneration($this->user)->fresh();

    // Doubling the output rate adds 6450 × $40 / 1M = $0.258, plus 25% = $0.3225.
    expect($generation->expected_cost->toDecimalString())->toBe('0.724950000');
});
