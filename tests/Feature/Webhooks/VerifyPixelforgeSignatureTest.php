<?php

use App\Jobs\ProcessPixelforgeWebhookJob;
use App\Models\WebhookDelivery;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;

/*
 * Every request to the webhook URL must carry Pixelforge-Signature: t=<unix time>,v1=<hex
 * HMAC-SHA256 of "<t>.<raw body>"> made with the webhook secret. Anything else gets a
 * 400 and nothing is stored or queued.
 */

beforeEach(function () {
    config(['services.pixelforge.webhook_secret' => PIXELFORGE_WEBHOOK_SECRET]);
    Queue::fake([ProcessPixelforgeWebhookJob::class]);
    $this->freezeTime();

    $this->body = json_encode(pixelforgeEvent('generation.succeeded', 'generation-succeeded'), JSON_THROW_ON_ERROR);
});

function expectWebhookIgnored(): void
{
    expect(WebhookDelivery::count())->toBe(0);
    Queue::assertNothingPushed();
}

it('accepts a correctly signed event', function () {
    postPixelforgeWebhook($this->body)->assertNoContent();

    expect(WebhookDelivery::count())->toBe(1);
});

it('accepts a signature exactly 300 seconds old', function () {
    postPixelforgeWebhook($this->body, [
        'Pixelforge-Signature' => pixelforgeSignature($this->body, now()->getTimestamp() - 300),
    ])->assertNoContent();
});

it('rejects a request that is not correctly signed', function (Closure $signature) {
    postPixelforgeWebhook($this->body, ['Pixelforge-Signature' => $signature($this->body)])
        ->assertBadRequest();

    expectWebhookIgnored();
})->with([
    'no signature header' => fn (string $body) => null,
    'an empty signature header' => fn (string $body) => '',
    'no timestamp' => fn (string $body) => 'v1='.hash_hmac('sha256', ".{$body}", PIXELFORGE_WEBHOOK_SECRET),
    'no signature' => fn (string $body) => 't='.now()->getTimestamp(),
    'a made-up signature' => fn (string $body) => 't='.now()->getTimestamp().',v1='.str_repeat('a', 64),
    'the wrong secret' => fn (string $body) => pixelforgeSignature($body, secret: 'whsec_someone_else'),
    'a timestamp more than 300 seconds old' => fn (string $body) => pixelforgeSignature($body, now()->getTimestamp() - 301),
    'a timestamp more than 300 seconds ahead' => fn (string $body) => pixelforgeSignature($body, now()->getTimestamp() + 301),
]);

it('rejects a body that was changed after it was signed', function () {
    $signature = pixelforgeSignature($this->body);
    $tampered = str_replace('"succeeded"', '"failed"', $this->body);

    postPixelforgeWebhook($tampered, ['Pixelforge-Signature' => $signature])->assertBadRequest();

    expectWebhookIgnored();
});

it('rejects a timestamp changed after signing', function () {
    $signature = pixelforgeSignature($this->body, now()->getTimestamp() - 60);
    $replayed = preg_replace('/^t=\d+/', 't='.now()->getTimestamp(), $signature);

    postPixelforgeWebhook($this->body, ['Pixelforge-Signature' => $replayed])->assertBadRequest();

    expectWebhookIgnored();
});

it('rejects everything when no webhook secret is configured', function (?string $secret) {
    config(['services.pixelforge.webhook_secret' => $secret]);

    postPixelforgeWebhook($this->body, ['Pixelforge-Signature' => pixelforgeSignature($this->body, secret: '')])
        ->assertBadRequest();

    expectWebhookIgnored();
})->with([
    'not set' => [null],
    'set to an empty string, as in .env.example' => [''],
]);

it('sits outside the web middleware group, since Pixelforge has no session or CSRF token', function () {
    $route = Route::getRoutes()->getByName('webhooks.pixelforge');

    expect($route)->not->toBeNull()
        ->and($route->methods())->toContain('POST')
        ->and($route->uri())->toBe('webhooks/pixelforge')
        ->and($route->gatherMiddleware())->not->toContain('web');
});
