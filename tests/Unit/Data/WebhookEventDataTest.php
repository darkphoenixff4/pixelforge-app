<?php

use App\Data\GenerationData;
use App\Data\WebhookEventData;
use App\Enums\GenerationStatus;
use App\Enums\WebhookType;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

it('reads the event envelope', function () {
    $event = WebhookEventData::from(pixelforgeFixture('event-succeeded'));

    expect($event->id)->toBe('evt_01JC2Z9B7K2M4P6R8T0V3X5Z7A')
        ->and($event->type)->toBe(WebhookType::Succeeded)
        ->and($event->createdAt->getTimestamp())->toBe(strtotime('2026-11-04T14:03:29Z'));
});

it('reads the generation nested at data.object', function () {
    $event = WebhookEventData::from(pixelforgeFixture('event-succeeded'));

    expect($event->generation)->toBeInstanceOf(GenerationData::class)
        ->and($event->generation->id)->toBe('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K')
        ->and($event->generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($event->generation->usage->reasoningTokens)->toBe(3184);
});

it('rejects an event without an id, since duplicates are detected by it', function () {
    $payload = pixelforgeFixture('event-succeeded');
    unset($payload['id']);

    WebhookEventData::from($payload);
})->throws(ValidationException::class);

it('rejects an event whose generation is invalid', function () {
    $payload = pixelforgeFixture('event-succeeded');
    $payload['data']['object']['status'] = 'exploded';

    WebhookEventData::from($payload);
})->throws(ValidationException::class);
