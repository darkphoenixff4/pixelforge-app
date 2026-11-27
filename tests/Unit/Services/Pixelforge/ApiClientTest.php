<?php

use App\Data\GenerationData;
use App\Data\PricingData;
use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Exceptions\PixelforgeException;
use App\Services\Pixelforge\ApiClient;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

const PIXELFORGE_TEST_URL = 'https://pixelforge.test/v1';

/**
 * A Pixelforge error body, in the shape every error response uses.
 *
 * @param  array<string, mixed>  $extra
 * @return array{error: array<string, mixed>}
 */
function pixelforgeError(string $type, string $code, string $message, array $extra = []): array
{
    return ['error' => ['type' => $type, 'code' => $code, 'message' => $message, ...$extra]];
}

function pixelforgeClient(): ApiClient
{
    return new ApiClient(url: PIXELFORGE_TEST_URL, apiKey: 'pf_test_key');
}

function createTestGeneration(): GenerationData
{
    return pixelforgeClient()->createGeneration(
        prompt: 'A lighthouse on a cliff at dawn, oil painting',
        size: ImageSize::Landscape,
        quality: ImageQuality::High,
        referenceImages: ['https://example.com/style.png'],
        generationId: '019a1b2c-3d4e-7f00-8a9b-0c1d2e3f4a5b',
    );
}

beforeEach(function () {
    Http::preventStrayRequests();
});

describe('createGeneration', function () {
    it('sends the generation with our id as the idempotency key and in the metadata', function () {
        Http::fake(['pixelforge.test/v1/generations' => Http::response(pixelforgeFixture('generation-queued'), 202)]);

        createTestGeneration();

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'https://pixelforge.test/v1/generations'
            && $request->hasHeader('Authorization', 'Bearer pf_test_key')
            && $request->hasHeader('Idempotency-Key', '019a1b2c-3d4e-7f00-8a9b-0c1d2e3f4a5b')
            && $request->hasHeader('Accept', 'application/json')
            && $request->data() === [
                'prompt' => 'A lighthouse on a cliff at dawn, oil painting',
                'size' => '1536x1024',
                'quality' => 'high',
                'reference_images' => ['https://example.com/style.png'],
                'metadata' => ['generation_id' => '019a1b2c-3d4e-7f00-8a9b-0c1d2e3f4a5b'],
            ]);
    });

    it('returns the queued generation Pixelforge accepted', function () {
        Http::fake(['pixelforge.test/v1/generations' => Http::response(pixelforgeFixture('generation-queued'), 202)]);

        $generation = createTestGeneration();

        expect($generation)->toBeInstanceOf(GenerationData::class)
            ->and($generation->id)->toBe('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K')
            ->and($generation->status)->toBe(GenerationStatus::Queued)
            ->and($generation->rates->outputTokens->toDecimalString())->toBe('40.000000000');
    });

    it('accepts a replayed request for the same idempotency key', function () {
        Http::fake(['pixelforge.test/v1/generations' => Http::response(
            pixelforgeFixture('generation-succeeded'),
            202,
            ['Idempotent-Replayed' => 'true'],
        )]);

        expect(createTestGeneration()->status)->toBe(GenerationStatus::Succeeded);
    });
});

describe('getGeneration', function () {
    it('fetches a generation by its Pixelforge id', function () {
        Http::fake(['pixelforge.test/v1/generations/gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K' => Http::response(pixelforgeFixture('generation-succeeded'))]);

        $generation = pixelforgeClient()->getGeneration('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K');

        expect($generation->status)->toBe(GenerationStatus::Succeeded)
            ->and($generation->usage->outputTokens)->toBe(6450);
        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && $request->hasHeader('Authorization', 'Bearer pf_test_key'));
    });

    it('throws not_found for a generation that is not ours', function () {
        Http::fake(['pixelforge.test/v1/generations/*' => Http::response(
            pixelforgeError('invalid_request_error', 'not_found', 'No such generation.'),
            404,
        )]);

        expect(fn () => pixelforgeClient()->getGeneration('gen_SOMEONE_ELSES'))
            ->toThrow(fn (PixelforgeException $e) => expect($e->apiCode)->toBe('not_found')
                ->and($e->status)->toBe(404)
                ->and($e->isRetryable())->toBeFalse());
    });
});

describe('pricing', function () {
    it('returns the current price list', function () {
        Http::fake(['pixelforge.test/v1/pricing' => Http::response(pixelforgeFixture('pricing'))]);

        $pricing = pixelforgeClient()->pricing();

        expect($pricing)->toBeInstanceOf(PricingData::class)
            ->and($pricing->rates->reasoningTokens->toDecimalString())->toBe('12.500000000');
    });

    it('asks Pixelforge only once while the price list is cached', function () {
        Http::fake(['pixelforge.test/v1/pricing' => Http::response(pixelforgeFixture('pricing'))]);

        pixelforgeClient()->pricing();
        pixelforgeClient()->pricing();

        Http::assertSentCount(1);
    });
});

describe('usage', function () {
    it('asks for the given UTC days and returns what Pixelforge billed', function () {
        Http::fake(['pixelforge.test/v1/usage*' => Http::response(pixelforgeFixture('usage'))]);

        $usage = pixelforgeClient()->usage(
            CarbonImmutable::parse('2026-11-01'),
            CarbonImmutable::parse('2026-11-02'),
        );

        expect($usage['total']['cost_usd'])->toBe('0.169080000')
            ->and($usage['data'])->toHaveCount(2);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://pixelforge.test/v1/usage?start_date=2026-11-01&end_date=2026-11-02');
    });
});

describe('errors', function () {
    it('turns an error response into an exception that says whether to retry', function (
        string $type,
        string $code,
        int $status,
        array $headers,
        ?int $retryAfter,
        bool $retryable,
    ) {
        Http::fake(['pixelforge.test/v1/generations' => Http::response(
            pixelforgeError($type, $code, 'Something went wrong.'),
            $status,
            $headers,
        )]);

        expect(fn () => createTestGeneration())
            ->toThrow(fn (PixelforgeException $e) => expect($e->apiCode)->toBe($code)
                ->and($e->type)->toBe($type)
                ->and($e->status)->toBe($status)
                ->and($e->getMessage())->toBe('Something went wrong.')
                ->and($e->retryAfter)->toBe($retryAfter)
                ->and($e->isRetryable())->toBe($retryable));
    })->with([
        'rate limit' => ['rate_limit_error', 'rate_limit_exceeded', 429, ['Retry-After' => '17'], 17, true],
        'concurrency limit' => ['rate_limit_error', 'concurrency_limit_exceeded', 429, ['Retry-After' => '5'], 5, true],
        'overloaded' => ['api_error', 'overloaded', 503, ['Retry-After' => '2'], 2, true],
        'daily limit' => ['rate_limit_error', 'daily_limit_exceeded', 429, [], null, false],
        'blocked prompt' => ['invalid_request_error', 'content_policy_violation', 400, [], null, false],
        'bad api key' => ['authentication_error', 'invalid_api_key', 401, [], null, false],
        'idempotency key reused' => ['idempotency_error', 'idempotency_key_reused', 409, [], null, false],
    ]);

    it('keeps the invalid parameter and every validation problem', function () {
        Http::fake(['pixelforge.test/v1/generations' => Http::response(
            pixelforgeError('invalid_request_error', 'validation_failed', 'The selected size is invalid.', [
                'param' => 'size',
                'errors' => ['size' => ['The size must be one of: 1024x1024, 1536x1024, 1024x1536.']],
            ]),
            422,
        )]);

        expect(fn () => createTestGeneration())
            ->toThrow(fn (PixelforgeException $e) => expect($e->apiCode)->toBe('validation_failed')
                ->and($e->param)->toBe('size')
                ->and($e->errors)->toBe(['size' => ['The size must be one of: 1024x1024, 1536x1024, 1024x1536.']])
                ->and($e->isRetryable())->toBeFalse());
    });

    it('leaves param and errors empty when Pixelforge does not send them', function () {
        Http::fake(['pixelforge.test/v1/generations' => Http::response(
            pixelforgeError('api_error', 'overloaded', 'Try again.'),
            503,
            ['Retry-After' => '2'],
        )]);

        expect(fn () => createTestGeneration())
            ->toThrow(fn (PixelforgeException $e) => expect($e->param)->toBeNull()
                ->and($e->errors)->toBe([]));
    });

    it('treats a server error without a Pixelforge error body as retryable', function () {
        Http::fake(['pixelforge.test/v1/generations' => Http::response('<html>Bad Gateway</html>', 502)]);

        expect(fn () => createTestGeneration())
            ->toThrow(fn (PixelforgeException $e) => expect($e->status)->toBe(502)
                ->and($e->apiCode)->toBe('unexpected_response')
                ->and($e->isRetryable())->toBeTrue());
    });

    it('lets connection failures through so the job can retry them', function () {
        Http::fake(['pixelforge.test/v1/generations' => Http::failedConnection()]);

        expect(fn () => createTestGeneration())->toThrow(ConnectionException::class);
    });
});

it('is built from the services config by the container', function () {
    config([
        'services.pixelforge.base_url' => 'https://configured.test/v1',
        'services.pixelforge.api_key' => 'pf_configured_key',
    ]);
    app()->forgetInstance(ApiClient::class);
    Http::fake(['configured.test/v1/generations/*' => Http::response(pixelforgeFixture('generation-queued'))]);

    app(ApiClient::class)->getGeneration('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K');

    Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://configured.test/v1/')
        && $request->hasHeader('Authorization', 'Bearer pf_configured_key'));
});
