<?php

use App\Aggregates\CreditAccountAggregate;
use App\Aggregates\GenerationAggregate;
use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Exceptions\PixelforgeException;
use App\Jobs\SubmitGenerationJob;
use App\Models\CreditAccount;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/*
 * The state CreateGeneration leaves behind: a queued generation with its maximum
 * price ($0.45715) held on a $10 account. Built from the aggregates directly so the
 * queue isn't faked and the settle-credits reactor still runs.
 */
function generationAwaitingSubmission(User $user): Generation
{
    CreditAccountAggregate::retrieve($user->uuid)->purchase(money('10.00'))->persist();

    $aggregate = GenerationAggregate::retrieve((string) Str::uuid7())
        ->request(
            userUuid: $user->uuid,
            prompt: 'A lighthouse on a cliff at dawn, oil painting',
            size: ImageSize::Landscape,
            quality: ImageQuality::High,
            referenceImages: ['https://example.com/style.png'],
            expectedCost: money('0.402450000'),
            maxCost: money('0.457150000'),
        )
        ->persist();

    CreditAccountAggregate::retrieve($user->uuid)->hold($aggregate->uuid(), money('0.457150000'))->persist();

    return Generation::findOrFail($aggregate->uuid());
}

/**
 * Run the job the way a worker would, with release() and fail() recorded instead of
 * touching a real queue.
 */
function runSubmitJob(Generation $generation): SubmitGenerationJob
{
    $job = (new SubmitGenerationJob($generation->id))->withFakeQueueInteractions();

    app()->call([$job, 'handle']);

    return $job;
}

function fakePixelforgeError(string $type, string $code, int $status, array $headers = []): void
{
    Http::fake(['*/generations' => Http::response(
        ['error' => ['type' => $type, 'code' => $code, 'message' => "Pixelforge said {$code}."]],
        $status,
        $headers,
    )]);
}

beforeEach(function () {
    Http::preventStrayRequests();
    $this->user = User::factory()->create();
    $this->generation = generationAwaitingSubmission($this->user);
});

describe('when Pixelforge accepts it', function () {
    beforeEach(function () {
        Http::fake(['*/generations' => Http::response(pixelforgeFixture('generation-queued'), 202)]);
    });

    it('sends the generation with its own id as the idempotency key', function () {
        runSubmitJob($this->generation);

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->hasHeader('Idempotency-Key', $this->generation->id)
            && $request['prompt'] === 'A lighthouse on a cliff at dawn, oil painting'
            && $request['size'] === '1536x1024'
            && $request['quality'] === 'high'
            && $request['reference_images'] === ['https://example.com/style.png']
            && $request['metadata'] === ['generation_id' => $this->generation->id]);
    });

    it('records the Pixelforge id and leaves the credits held', function () {
        $job = runSubmitJob($this->generation);

        $generation = $this->generation->fresh();

        expect($generation->provider_id)->toBe('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K')
            ->and($generation->status)->toBe(GenerationStatus::Queued)
            ->and($generation->submitted_at)->not->toBeNull()
            ->and(CreditAccount::findOrFail($this->user->id)->held->toDecimalString())->toBe('0.457150000');
        $job->assertNotReleased();
        $job->assertNotFailed();
    });
});

describe('when Pixelforge is busy', function () {
    it('tries again after the time Pixelforge asks for', function (string $type, string $code, int $status, int $retryAfter) {
        fakePixelforgeError($type, $code, $status, ['Retry-After' => (string) $retryAfter]);

        $job = runSubmitJob($this->generation);

        $job->assertReleased(delay: $retryAfter);
        expect($this->generation->fresh()->status)->toBe(GenerationStatus::Queued)
            ->and(CreditAccount::findOrFail($this->user->id)->held->toDecimalString())->toBe('0.457150000');
    })->with([
        'too many at once' => ['rate_limit_error', 'concurrency_limit_exceeded', 429, 5],
        'too many requests' => ['rate_limit_error', 'rate_limit_exceeded', 429, 17],
        'overloaded' => ['api_error', 'overloaded', 503, 2],
    ]);

    it('tries again after 5 seconds when the connection fails', function () {
        Http::fake(['*/generations' => Http::failedConnection()]);

        $job = runSubmitJob($this->generation);

        $job->assertReleased(delay: 5);
        expect($this->generation->fresh()->status)->toBe(GenerationStatus::Queued);
    });

    it('counts each retry so the user can see Pixelforge is busy', function () {
        fakePixelforgeError('api_error', 'overloaded', 503, ['Retry-After' => '2']);

        runSubmitJob($this->generation);
        runSubmitJob($this->generation);

        $generation = $this->generation->fresh();

        expect($generation->status)->toBe(GenerationStatus::Queued)
            ->and($generation->submission_retries)->toBe(2)
            ->and($generation->submission_delay_code)->toBe('overloaded');
    });

    it('counts a failed connection as a retry', function () {
        Http::fake(['*/generations' => Http::failedConnection()]);

        runSubmitJob($this->generation);

        $generation = $this->generation->fresh();

        expect($generation->submission_retries)->toBe(1)
            ->and($generation->submission_delay_code)->toBe('connection_failed');
    });

    it('does not count a retry for a generation that has already failed', function () {
        GenerationAggregate::retrieve($this->generation->id)
            ->submissionFailed('submission_failed', SubmitGenerationJob::GAVE_UP_MESSAGE)
            ->persist();

        GenerationAggregate::retrieve($this->generation->id)->submissionDelayed('overloaded')->persist();

        $generation = $this->generation->fresh();

        expect($generation->status)->toBe(GenerationStatus::Failed)
            ->and($generation->submission_retries)->toBe(0)
            ->and($generation->submission_delay_code)->toBeNull();
    });

    it('stops retrying after 10 minutes', function () {
        $this->freezeTime();

        $job = new SubmitGenerationJob($this->generation->id);

        expect($job->retryUntil()->getTimestamp())->toBe(now()->addMinutes(10)->getTimestamp());
    });
});

describe('when Pixelforge refuses it', function () {
    it('fails the generation straight away and gives the credits back', function (string $type, string $code, int $status, string $message) {
        fakePixelforgeError($type, $code, $status);

        $job = runSubmitJob($this->generation);

        $generation = $this->generation->fresh();
        $account = CreditAccount::findOrFail($this->user->id);

        expect($generation->status)->toBe(GenerationStatus::Failed)
            ->and($generation->error_code)->toBe($code)
            ->and($generation->error_message)->toBe($message)
            ->and($account->held->toDecimalString())->toBe('0.000000000')
            ->and($account->balance->toDecimalString())->toBe('10.000000000');
        $job->assertNotReleased();
    })->with([
        // The user can act on these, so they see what Pixelforge said.
        'blocked prompt' => ['invalid_request_error', 'content_policy_violation', 400, 'Pixelforge said content_policy_violation.'],
        'daily limit' => ['rate_limit_error', 'daily_limit_exceeded', 429, 'Pixelforge said daily_limit_exceeded.'],
        'invalid parameters' => ['invalid_request_error', 'validation_failed', 422, 'Pixelforge said validation_failed.'],
        // Our own misconfiguration: the user only sees a general message.
        'bad api key' => ['authentication_error', 'invalid_api_key', 401, 'Something has gone wrong. Please contact the site administrator.'],
    ]);
});

describe('when it runs out of retries', function () {
    /*
     * A job that keeps releasing itself is failed by the worker once retryUntil passes,
     * and Laravel hands failed() a MaxAttemptsExceededException, not the last
     * Pixelforge error, so the reason covers both a busy and an unreachable Pixelforge.
     */
    it('fails the generation with a busy-or-unreachable reason and gives the credits back', function () {
        $job = new SubmitGenerationJob($this->generation->id);

        $job->failed(new MaxAttemptsExceededException(SubmitGenerationJob::class.' has been attempted too many times.'));

        $generation = $this->generation->fresh();

        expect($generation->status)->toBe(GenerationStatus::Failed)
            ->and($generation->error_code)->toBe('submission_failed')
            ->and($generation->error_message)->toBe(SubmitGenerationJob::GAVE_UP_MESSAGE)
            ->and(CreditAccount::findOrFail($this->user->id)->held->toDecimalString())->toBe('0.000000000');
    });

    it('fails the generation with Pixelforge’s reason when a Pixelforge error escapes the job', function () {
        $job = new SubmitGenerationJob($this->generation->id);
        $error = new PixelforgeException(
            type: 'api_error',
            apiCode: 'overloaded',
            status: 503,
            message: 'Pixelforge is temporarily overloaded.',
            retryAfter: 2,
        );

        $job->failed($error);

        $generation = $this->generation->fresh();

        expect($generation->status)->toBe(GenerationStatus::Failed)
            ->and($generation->error_code)->toBe('overloaded')
            ->and($generation->error_message)->toBe($error->getUserFacingMessage())
            ->and(CreditAccount::findOrFail($this->user->id)->held->toDecimalString())->toBe('0.000000000');
    });
});

it('does not send a generation that has already failed', function () {
    GenerationAggregate::retrieve($this->generation->id)->submissionFailed('overloaded', 'Gave up.')->persist();
    Http::fake();

    $job = runSubmitJob($this->generation);

    Http::assertNothingSent();
    $job->assertNotReleased();
});

it('does not send a generation Pixelforge already has', function () {
    GenerationAggregate::retrieve($this->generation->id)
        ->submitted(pixelforgeSnapshot('generation-queued'))
        ->persist();
    Http::fake();

    runSubmitJob($this->generation);

    Http::assertNothingSent();
});
