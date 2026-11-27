<?php

use App\Aggregates\CreditAccountAggregate;
use App\Aggregates\GenerationAggregate;
use App\Enums\CreditTransactionType;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Models\CreditAccount;
use App\Models\User;
use App\Projectors\GenerationProjector;
use Illuminate\Support\Str;

/*
 * The full path the Generate button will take: request the generation, hold its
 * maximum price ($0.46734375 here, the max cost plus 25%), and have Pixelforge
 * accept it. The reactor then settles the hold when the generation finishes.
 *
 * The generation-succeeded fixture bills the user $0.3818875.
 */

function submitHeldGeneration(User $user): GenerationAggregate
{
    $generation = GenerationAggregate::retrieve((string) Str::uuid7())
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

    CreditAccountAggregate::retrieve($user->uuid)
        ->hold($generation->uuid(), money('0.467343750'))
        ->persist();

    return $generation->submitted(pixelforgeSnapshot('generation-queued'))->persist();
}

function creditAccountOf(User $user): CreditAccount
{
    return CreditAccount::findOrFail($user->id);
}

beforeEach(function () {
    $this->user = User::factory()->create();
    CreditAccountAggregate::retrieve($this->user->uuid)->purchase(money('10.00'))->persist();
});

it('charges the actual price and frees the hold when a generation succeeds', function () {
    $generation = submitHeldGeneration($this->user);

    $generation->syncWithProvider(pixelforgeSnapshot('generation-succeeded'))->persist();

    $account = creditAccountOf($this->user);
    $charge = $this->user->creditTransactions()->where('type', CreditTransactionType::Charge)->sole();

    expect($account->balance->toDecimalString())->toBe('9.618112500')
        ->and($account->held->toDecimalString())->toBe('0.000000000')
        ->and($charge->generation_id)->toBe($generation->uuid())
        ->and($charge->amount->toDecimalString())->toBe('-0.381887500');
});

it('gives the hold back when a generation fails', function () {
    $generation = submitHeldGeneration($this->user);

    $generation->syncWithProvider(pixelforgeSnapshot('generation-failed'))->persist();

    $account = creditAccountOf($this->user);

    expect($account->balance->toDecimalString())->toBe('10.000000000')
        ->and($account->held->toDecimalString())->toBe('0.000000000')
        ->and($this->user->creditTransactions()->where('type', CreditTransactionType::Charge)->exists())->toBeFalse();
});

it('gives the hold back when Pixelforge rejects the submission', function () {
    $generation = GenerationAggregate::retrieve((string) Str::uuid7())
        ->request(
            userUuid: $this->user->uuid,
            prompt: 'Something Pixelforge will refuse [blocked]',
            size: ImageSize::Square,
            quality: ImageQuality::Medium,
            referenceImages: [],
            expectedCost: money('0.072250000'),
            maxCost: money('0.086325000'),
        )
        ->persist();
    CreditAccountAggregate::retrieve($this->user->uuid)->hold($generation->uuid(), money('0.107906250'))->persist();

    $generation->submissionFailed('content_blocked', 'The prompt was blocked.')->persist();

    $account = creditAccountOf($this->user);

    expect($account->balance->toDecimalString())->toBe('10.000000000')
        ->and($account->held->toDecimalString())->toBe('0.000000000');
});

it('leaves the hold in place while the generation is still processing', function () {
    $generation = submitHeldGeneration($this->user);

    $generation->syncWithProvider(pixelforgeSnapshot('generation-queued', [
        'status' => 'processing',
        'started_at' => '2026-11-04T14:03:13Z',
    ]))->persist();

    expect(creditAccountOf($this->user)->held->toDecimalString())->toBe('0.467343750')
        ->and(creditAccountOf($this->user)->balance->toDecimalString())->toBe('10.000000000');
});

it('charges once when the success is reported twice', function () {
    $generation = submitHeldGeneration($this->user);

    GenerationAggregate::retrieve($generation->uuid())->syncWithProvider(pixelforgeSnapshot('generation-succeeded'))->persist();
    GenerationAggregate::retrieve($generation->uuid())->syncWithProvider(pixelforgeSnapshot('generation-succeeded'))->persist();

    expect(creditAccountOf($this->user)->balance->toDecimalString())->toBe('9.618112500')
        ->and($this->user->creditTransactions()->where('type', CreditTransactionType::Charge)->count())->toBe(1);
});

it('settles each generation separately', function () {
    $succeeds = submitHeldGeneration($this->user);
    $fails = GenerationAggregate::retrieve((string) Str::uuid7())
        ->request(
            userUuid: $this->user->uuid,
            prompt: 'A second picture [fail]',
            size: ImageSize::Square,
            quality: ImageQuality::Medium,
            referenceImages: [],
            expectedCost: money('0.072250000'),
            maxCost: money('0.086325000'),
        )
        ->persist();
    CreditAccountAggregate::retrieve($this->user->uuid)->hold($fails->uuid(), money('0.107906250'))->persist();
    $fails->submitted(pixelforgeSnapshot('generation-queued', ['id' => 'gen_SECOND']))->persist();

    $succeeds->syncWithProvider(pixelforgeSnapshot('generation-succeeded'))->persist();
    $fails->syncWithProvider(pixelforgeSnapshot('generation-failed', ['id' => 'gen_SECOND']))->persist();

    $account = creditAccountOf($this->user);

    expect($account->balance->toDecimalString())->toBe('9.618112500')
        ->and($account->held->toDecimalString())->toBe('0.000000000');
});

it('does not charge again when the generation events are replayed', function () {
    $generation = submitHeldGeneration($this->user);
    $generation->syncWithProvider(pixelforgeSnapshot('generation-succeeded'))->persist();

    $this->artisan('event-sourcing:replay', ['projector' => [GenerationProjector::class], '--force' => true])
        ->assertSuccessful();

    expect(creditAccountOf($this->user)->balance->toDecimalString())->toBe('9.618112500')
        ->and($this->user->creditTransactions()->where('type', CreditTransactionType::Charge)->count())->toBe(1);
});
