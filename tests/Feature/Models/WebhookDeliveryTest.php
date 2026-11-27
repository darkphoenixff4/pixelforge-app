<?php

use App\Enums\WebhookType;
use App\Models\WebhookDelivery;

/**
 * The row the webhook controller inserts. insertOrIgnore skips Eloquent casts,
 * so the payload and enum are stored as their raw values.
 *
 * @return array<string, mixed>
 */
function deliveryRow(string $eventId, int $attempt = 1): array
{
    return [
        'id' => $eventId,
        'type' => WebhookType::Succeeded->value,
        'provider_generation_id' => 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
        'attempt' => $attempt,
        'payload' => json_encode(['id' => $eventId, 'type' => WebhookType::Succeeded->value]),
        'received_at' => now(),
    ];
}

it('keeps only the first copy of an event delivered twice', function () {
    $eventId = 'evt_01JC2Z9B7K2M4P6R8T0V3X5Z7A';

    $firstInserted = WebhookDelivery::query()->insertOrIgnore(deliveryRow($eventId, attempt: 1));
    $secondInserted = WebhookDelivery::query()->insertOrIgnore(deliveryRow($eventId, attempt: 2));

    expect($firstInserted)->toBe(1)
        ->and($secondInserted)->toBe(0)
        ->and(WebhookDelivery::count())->toBe(1)
        ->and(WebhookDelivery::findOrFail($eventId)->attempt)->toBe(1);
});

it('counts how many times a duplicate event was received', function () {
    $delivery = WebhookDelivery::factory()->create();

    WebhookDelivery::whereKey($delivery->id)->increment('times_received');

    expect($delivery->fresh()->times_received)->toBe(2);
});

it('uses the Pixelforge event id as a string primary key', function () {
    $delivery = WebhookDelivery::factory()->create(['id' => 'evt_01JC2Z9B7K2M4P6R8T0V3X5Z7A']);

    expect($delivery->getKey())->toBe('evt_01JC2Z9B7K2M4P6R8T0V3X5Z7A')
        ->and($delivery->getIncrementing())->toBeFalse()
        ->and(WebhookDelivery::find('evt_01JC2Z9B7K2M4P6R8T0V3X5Z7A'))->not->toBeNull();
});

it('accepts events for generations it does not know about', function () {
    WebhookDelivery::factory()->create(['provider_generation_id' => 'gen_NOT_IN_OUR_DATABASE']);

    expect(WebhookDelivery::where('provider_generation_id', 'gen_NOT_IN_OUR_DATABASE')->exists())->toBeTrue();
});

it('accepts events that have no generation at all', function () {
    $delivery = WebhookDelivery::factory()->create([
        'type' => WebhookType::Ping,
        'provider_generation_id' => null,
    ]);

    expect($delivery->fresh()->type)->toBe(WebhookType::Ping);
});

it('casts the payload, type and timestamps', function () {
    $delivery = WebhookDelivery::factory()->processed()->create()->fresh();

    expect($delivery->type)->toBe(WebhookType::Succeeded)
        ->and($delivery->payload)->toBeArray()->toHaveKey('data.object.status', 'succeeded')
        ->and($delivery->processed_at)->not->toBeNull()
        ->and($delivery->failed_at)->toBeNull();
});

it('records why processing failed', function () {
    $delivery = WebhookDelivery::factory()->failed('Payload failed validation.')->create()->fresh();

    expect($delivery->failed_at)->not->toBeNull()
        ->and($delivery->error)->toBe('Payload failed validation.')
        ->and($delivery->processed_at)->toBeNull();
});
