<?php

use App\Aggregates\CreditAccountAggregate;
use App\Data\GenerationData;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Load a Pixelforge API payload from tests/Fixtures/pixelforge as an array.
 *
 * @return array<string, mixed>
 */
function pixelforgeFixture(string $name): array
{
    return json_decode(
        file_get_contents(__DIR__."/Fixtures/pixelforge/{$name}.json"),
        associative: true,
        flags: JSON_THROW_ON_ERROR,
    );
}

/**
 * A Pixelforge generation object from a fixture, with some fields replaced.
 *
 * @param  array<string, mixed>  $overrides
 */
function pixelforgeSnapshot(string $fixture, array $overrides = []): GenerationData
{
    return GenerationData::from([...pixelforgeFixture($fixture), ...$overrides]);
}

const PIXELFORGE_WEBHOOK_SECRET = 'whsec_test_secret';

/**
 * The Pixelforge-Signature header for a body: t=<unix time>,v1=<hex HMAC-SHA256 of "t.body">.
 */
function pixelforgeSignature(string $body, ?int $timestamp = null, string $secret = PIXELFORGE_WEBHOOK_SECRET): string
{
    $timestamp ??= now()->getTimestamp();

    return "t={$timestamp},v1=".hash_hmac('sha256', "{$timestamp}.{$body}", $secret);
}

/**
 * A webhook event wrapping a generation fixture, as Pixelforge sends it.
 *
 * @param  array<string, mixed>  $generation  fields to replace in the generation fixture
 * @return array<string, mixed>
 */
function pixelforgeEvent(string $type, string $fixture, array $generation = [], ?string $eventId = null): array
{
    return [
        'id' => $eventId ?? 'evt_'.Str::ulid(),
        'object' => 'event',
        'type' => $type,
        'created_at' => '2026-11-04T14:03:29Z',
        'data' => ['object' => [...pixelforgeFixture($fixture), ...$generation]],
    ];
}

/**
 * POST a raw body to the webhook URL with the headers Pixelforge sends, signed with the
 * test secret. Pass a header as null to leave it out.
 *
 * @param  array<string, string|null>  $headers
 */
function postPixelforgeWebhook(string $body, array $headers = []): TestResponse
{
    $event = json_decode($body, associative: true);

    $headers = array_filter([
        'Content-Type' => 'application/json',
        'User-Agent' => 'Pixelforge-Webhooks/1.0',
        'Pixelforge-Event-Id' => $event['id'] ?? null,
        'Pixelforge-Event-Type' => $event['type'] ?? null,
        'Pixelforge-Delivery-Attempt' => '1',
        'Pixelforge-Signature' => pixelforgeSignature($body),
        ...$headers,
    ], fn (?string $value) => $value !== null);

    /*
     * call() ignores withHeaders(), so pass the headers as server variables the way
     * PHP would: HTTP_<NAME>, except CONTENT_TYPE which has no prefix.
     */
    $server = collect($headers)->mapWithKeys(function (string $value, string $name) {
        $name = strtr(strtoupper($name), '-', '_');

        return [$name === 'CONTENT_TYPE' ? $name : "HTTP_{$name}" => $value];
    })->all();

    return test()->call('POST', '/webhooks/pixelforge', server: $server, content: $body);
}

/**
 * Credit a user's account through the aggregate, the way Buy credits does.
 */
function giveCredits(User $user, string $amount): void
{
    CreditAccountAggregate::retrieve($user->uuid)->purchase(money($amount))->persist();
}

/**
 * The Generate form for the lighthouse prompt, which the pricing fixture prices at
 * $0.40245 expected and $0.45715 at most (user prices, with the 25% markup).
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function generationForm(array $overrides = []): array
{
    return [
        'prompt' => 'A lighthouse on a cliff at dawn, oil painting',
        'size' => '1536x1024',
        'quality' => 'high',
        'reference_images' => ['https://example.com/style.png'],
        ...$overrides,
    ];
}
