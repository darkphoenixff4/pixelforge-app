<?php

use App\Enums\WebhookType;
use App\Jobs\ProcessPixelforgeWebhookJob;
use App\Models\WebhookDelivery;
use Illuminate\Support\Facades\Queue;

/*
 * The controller only records the delivery and queues it, so it answers well within
 * Pixelforge's 10 seconds. A repeated event id is counted but never queued twice.
 */

beforeEach(function () {
    config(['services.pixelforge.webhook_secret' => PIXELFORGE_WEBHOOK_SECRET]);
    Queue::fake([ProcessPixelforgeWebhookJob::class]);

    $this->event = pixelforgeEvent(
        'generation.succeeded',
        'generation-succeeded',
        eventId: 'evt_01JC2Z9B7K2M4P6R8T0V3X5Z7A',
    );
    $this->body = json_encode($this->event, JSON_THROW_ON_ERROR);
});

it('records a new event and queues it for processing', function () {
    $this->freezeTime();

    postPixelforgeWebhook($this->body, ['Pixelforge-Delivery-Attempt' => '2'])->assertNoContent();

    $delivery = WebhookDelivery::findOrFail('evt_01JC2Z9B7K2M4P6R8T0V3X5Z7A');

    expect($delivery->type)->toBe(WebhookType::Succeeded)
        ->and($delivery->provider_generation_id)->toBe('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K')
        ->and($delivery->attempt)->toBe(2)
        ->and($delivery->times_received)->toBe(1)
        ->and($delivery->payload)->toEqual($this->event)
        ->and($delivery->received_at->getTimestamp())->toBe(now()->getTimestamp())
        ->and($delivery->processed_at)->toBeNull();
    Queue::assertPushed(
        ProcessPixelforgeWebhookJob::class,
        fn (ProcessPixelforgeWebhookJob $job) => $job->eventId === 'evt_01JC2Z9B7K2M4P6R8T0V3X5Z7A',
    );
});

it('counts a repeated event but queues it only once', function () {
    postPixelforgeWebhook($this->body, ['Pixelforge-Delivery-Attempt' => '1'])->assertNoContent();
    postPixelforgeWebhook($this->body, ['Pixelforge-Delivery-Attempt' => '3'])->assertNoContent();

    $delivery = WebhookDelivery::findOrFail('evt_01JC2Z9B7K2M4P6R8T0V3X5Z7A');

    expect(WebhookDelivery::count())->toBe(1)
        ->and($delivery->times_received)->toBe(2)
        ->and($delivery->attempt)->toBe(3);
    Queue::assertPushed(ProcessPixelforgeWebhookJob::class, 1);
});

it('queues each different event for the same generation', function () {
    postPixelforgeWebhook(json_encode(pixelforgeEvent('generation.processing', 'generation-queued', [
        'status' => 'processing',
        'started_at' => '2026-11-04T14:03:13Z',
    ]), JSON_THROW_ON_ERROR))->assertNoContent();
    postPixelforgeWebhook($this->body)->assertNoContent();

    expect(WebhookDelivery::where('provider_generation_id', 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K')->count())->toBe(2);
    Queue::assertPushed(ProcessPixelforgeWebhookJob::class, 2);
});

it('acknowledges a test ping without recording or queueing anything', function () {
    $ping = json_encode([
        'id' => 'evt_01JC3PING0000000000000000',
        'object' => 'event',
        'type' => 'ping',
        'created_at' => '2026-11-04T14:03:29Z',
        'data' => ['object' => null],
    ], JSON_THROW_ON_ERROR);

    postPixelforgeWebhook($ping)->assertNoContent();

    expect(WebhookDelivery::count())->toBe(0);
    Queue::assertNothingPushed();
});
