<?php

use App\Aggregates\CreditAccountAggregate;
use App\Aggregates\GenerationAggregate;
use App\Enums\CreditTransactionType;
use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Enums\WebhookType;
use App\Jobs\ProcessPixelforgeWebhookJob;
use App\Models\CreditAccount;
use App\Models\Generation;
use App\Models\User;
use App\Models\WebhookDelivery;
use Illuminate\Support\Str;

/*
 * The job applies a stored delivery to the generation through syncWithProvider(), with
 * the real aggregates, projectors and settle-credits reactor running.
 *
 * The generation holds $0.46734375 on a $10 account. The generation-succeeded fixture
 * bills the user $0.3818875.
 */

/**
 * A generation the user has paid a hold for, optionally already accepted by Pixelforge.
 */
function generationAwaitingWebhook(User $user, bool $submitted = true): Generation
{
    $aggregate = GenerationAggregate::retrieve((string) Str::uuid7())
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

    CreditAccountAggregate::retrieve($user->uuid)->hold($aggregate->uuid(), money('0.467343750'))->persist();

    if ($submitted) {
        $aggregate->submitted(pixelforgeSnapshot('generation-queued'))->persist();
    }

    return Generation::findOrFail($aggregate->uuid());
}

/**
 * A delivery the controller stored, for a generation fixture tagged with our generation id.
 *
 * @param  array<string, mixed>  $overrides  fields to replace in the generation fixture
 */
function storedDelivery(WebhookType $type, string $fixture, ?string $generationId, array $overrides = []): WebhookDelivery
{
    $metadata = $generationId === null ? [] : ['generation_id' => $generationId];
    $event = pixelforgeEvent($type->value, $fixture, ['metadata' => $metadata, ...$overrides]);

    return WebhookDelivery::factory()->create([
        'id' => $event['id'],
        'type' => $type,
        'provider_generation_id' => $event['data']['object']['id'],
        'payload' => $event,
    ]);
}

function processDelivery(WebhookDelivery $delivery): void
{
    app()->call([new ProcessPixelforgeWebhookJob($delivery->id), 'handle']);
}

function chargesFor(Generation $generation): int
{
    return $generation->creditTransactions()->where('type', CreditTransactionType::Charge)->count();
}

beforeEach(function () {
    $this->user = User::factory()->create();
    CreditAccountAggregate::retrieve($this->user->uuid)->purchase(money('10.00'))->persist();
    $this->generation = generationAwaitingWebhook($this->user);
});

it('marks the generation as processing', function () {
    processDelivery(storedDelivery(WebhookType::Processing, 'generation-queued', $this->generation->id, [
        'status' => 'processing',
        'started_at' => '2026-11-04T14:03:13Z',
    ]));

    $generation = $this->generation->fresh();

    expect($generation->status)->toBe(GenerationStatus::Processing)
        ->and($generation->started_at->toIso8601ZuluString())->toBe('2026-11-04T14:03:13Z');
});

it('charges the actual price once when the generation succeeds', function () {
    $delivery = storedDelivery(WebhookType::Succeeded, 'generation-succeeded', $this->generation->id);

    processDelivery($delivery);

    $generation = $this->generation->fresh();
    $account = CreditAccount::findOrFail($this->user->id);

    expect($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->user_cost->toDecimalString())->toBe('0.381887500')
        ->and($generation->image_url)->not->toBeNull()
        ->and($account->balance->toDecimalString())->toBe('9.618112500')
        ->and($account->held->toDecimalString())->toBe('0.000000000')
        ->and(chargesFor($generation))->toBe(1)
        ->and($delivery->fresh()->processed_at)->not->toBeNull();
});

it('fails the generation without charging when Pixelforge reports a failure', function () {
    processDelivery(storedDelivery(WebhookType::Failed, 'generation-failed', $this->generation->id));

    $generation = $this->generation->fresh();
    $account = CreditAccount::findOrFail($this->user->id);

    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->error_code)->toBe('internal_error')
        ->and($account->balance->toDecimalString())->toBe('10.000000000')
        ->and($account->held->toDecimalString())->toBe('0.000000000')
        ->and(chargesFor($generation))->toBe(0);
});

it('ignores a processing event that arrives after the generation succeeded', function () {
    processDelivery(storedDelivery(WebhookType::Succeeded, 'generation-succeeded', $this->generation->id));
    $lateProcessing = storedDelivery(WebhookType::Processing, 'generation-queued', $this->generation->id, [
        'status' => 'processing',
        'started_at' => '2026-11-04T14:03:13Z',
    ]);

    processDelivery($lateProcessing);

    expect($this->generation->fresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and(chargesFor($this->generation))->toBe(1)
        ->and($lateProcessing->fresh()->processed_at)->not->toBeNull();
});

it('charges only once when the same success is reported twice', function () {
    processDelivery(storedDelivery(WebhookType::Succeeded, 'generation-succeeded', $this->generation->id));
    processDelivery(storedDelivery(WebhookType::Succeeded, 'generation-succeeded', $this->generation->id));

    expect(chargesFor($this->generation))->toBe(1)
        ->and(CreditAccount::findOrFail($this->user->id)->balance->toDecimalString())->toBe('9.618112500');
});

it('applies a webhook that arrives before the submission was recorded', function () {
    $raced = generationAwaitingWebhook($this->user, submitted: false);

    processDelivery(storedDelivery(WebhookType::Succeeded, 'generation-succeeded', $raced->id, [
        'id' => 'gen_01JC3RACED00000000000000AA',
    ]));

    $raced = $raced->fresh();

    expect($raced->provider_id)->toBe('gen_01JC3RACED00000000000000AA')
        ->and($raced->status)->toBe(GenerationStatus::Succeeded)
        ->and(chargesFor($raced))->toBe(1);
});

it('marks a delivery for a generation we do not know as failed without throwing', function (?string $generationId) {
    $delivery = storedDelivery(WebhookType::Succeeded, 'generation-succeeded', $generationId);

    processDelivery($delivery);

    $delivery = $delivery->fresh();

    expect($delivery->failed_at)->not->toBeNull()
        ->and($delivery->error)->not->toBeEmpty()
        ->and($delivery->processed_at)->toBeNull()
        ->and($this->generation->fresh()->status)->toBe(GenerationStatus::Queued)
        ->and(chargesFor($this->generation))->toBe(0);
})->with([
    'an id that is not ours' => [fn () => (string) Str::uuid7()],
    'no generation id in the metadata' => [null],
]);
