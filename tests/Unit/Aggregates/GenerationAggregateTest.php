<?php

use App\Aggregates\GenerationAggregate;
use App\Data\GenerationData;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\StorableEvents\Generations\GenerationCostAbsorbed;
use App\StorableEvents\Generations\GenerationFailed;
use App\StorableEvents\Generations\GenerationRequested;
use App\StorableEvents\Generations\GenerationStartedProcessing;
use App\StorableEvents\Generations\GenerationSubmissionFailed;
use App\StorableEvents\Generations\GenerationSubmitted;
use App\StorableEvents\Generations\GenerationSucceeded;
use Carbon\CarbonImmutable;
use Tests\TestCase;

uses(TestCase::class);

/*
 * Events are stored as JSON, so they hold only scalars, arrays and Carbon dates:
 * enums as their string value, money as integer nanodollars, and usage/rates as
 * snake_case arrays (the same shape the generations table and its factory use, and
 * what TokenUsageData::from() / TokenRateData::from() read back).
 *
 * Costs below come from the generation-succeeded fixture:
 * 12×$5 + 765×$10 + 6450×$40 + 3184×$12.50 per 1M = $0.30551 → 305_510_000,
 * plus the 25% markup = $0.3818875 → 381_887_500.
 */

function processingSnapshot(): GenerationData
{
    return pixelforgeSnapshot('generation-queued', [
        'status' => 'processing',
        'started_at' => '2026-11-04T14:03:13Z',
    ]);
}

function generationRequested(): GenerationRequested
{
    return new GenerationRequested(
        userUuid: '019a1b2c-0000-7000-8000-000000000001',
        prompt: 'A lighthouse on a cliff at dawn, oil painting',
        size: '1536x1024',
        quality: 'high',
        referenceImages: ['https://example.com/style.png'],
        expectedCost: 330_050_000,
        maxCost: 373_875_000,
    );
}

function generationSubmitted(): GenerationSubmitted
{
    return new GenerationSubmitted(
        providerId: 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
        rates: [
            'input_text_tokens' => '5.000000000',
            'input_image_tokens' => '10.000000000',
            'output_tokens' => '40.000000000',
            'reasoning_tokens' => '12.500000000',
        ],
    );
}

function generationStartedProcessing(): GenerationStartedProcessing
{
    return new GenerationStartedProcessing(startedAt: CarbonImmutable::parse('2026-11-04T14:03:13Z'));
}

function generationSucceeded(): GenerationSucceeded
{
    return new GenerationSucceeded(
        usage: [
            'input_text_tokens' => 12,
            'input_image_tokens' => 765,
            'output_tokens' => 6450,
            'reasoning_tokens' => 3184,
            'total_tokens' => 10411,
        ],
        rates: generationSubmitted()->rates,
        providerCost: 305_510_000,
        userCost: 381_887_500,
        imageUrl: 'https://pixelforge.promptedit.dev/images/gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K.png?expires=1762351409&signature=abc123',
        imageUrlExpiresAt: CarbonImmutable::parse('2026-11-05T14:03:29Z'),
        completedAt: CarbonImmutable::parse('2026-11-04T14:03:29Z'),
    );
}

function generationFailed(): GenerationFailed
{
    return new GenerationFailed(
        code: 'internal_error',
        message: 'Something went wrong on our side while generating. You were not charged; please retry.',
        completedAt: CarbonImmutable::parse('2026-11-04T14:03:20Z'),
    );
}

describe('request', function () {
    it('records what the user asked for and what it should cost', function () {
        GenerationAggregate::fake()
            ->when(fn (GenerationAggregate $generation) => $generation->request(
                userUuid: '019a1b2c-0000-7000-8000-000000000001',
                prompt: 'A lighthouse on a cliff at dawn, oil painting',
                size: ImageSize::Landscape,
                quality: ImageQuality::High,
                referenceImages: ['https://example.com/style.png'],
                expectedCost: money('0.330050000'),
                maxCost: money('0.373875000'),
            ))
            ->assertRecorded([generationRequested()]);
    });

    it('ignores a second request for the same generation', function () {
        GenerationAggregate::fake()
            ->given([generationRequested()])
            ->when(fn (GenerationAggregate $generation) => $generation->request(
                userUuid: '019a1b2c-0000-7000-8000-000000000001',
                prompt: 'Something else',
                size: ImageSize::Square,
                quality: ImageQuality::Low,
                referenceImages: [],
                expectedCost: money('0.010000000'),
                maxCost: money('0.020000000'),
            ))
            ->assertNothingRecorded();
    });
});

describe('submit', function () {
    it('records the Pixelforge id and the rates it will be billed at', function () {
        GenerationAggregate::fake()
            ->given([generationRequested()])
            ->when(fn (GenerationAggregate $generation) => $generation->submitted(pixelforgeSnapshot('generation-queued')))
            ->assertRecorded([generationSubmitted()]);
    });

    it('ignores a second submission', function () {
        GenerationAggregate::fake()
            ->given([generationRequested(), generationSubmitted()])
            ->when(fn (GenerationAggregate $generation) => $generation->submitted(pixelforgeSnapshot('generation-queued')))
            ->assertNothingRecorded();
    });

    it('ignores the POST response when a webhook already finished the generation', function () {
        GenerationAggregate::fake()
            ->given([generationRequested(), generationSubmitted(), generationSucceeded()])
            ->when(fn (GenerationAggregate $generation) => $generation->submitted(pixelforgeSnapshot('generation-queued')))
            ->assertNothingRecorded();
    });

    it('records a submission Pixelforge rejected', function () {
        GenerationAggregate::fake()
            ->given([generationRequested()])
            ->when(fn (GenerationAggregate $generation) => $generation->submissionFailed('content_blocked', 'The prompt was blocked.'))
            ->assertRecorded([new GenerationSubmissionFailed(code: 'content_blocked', message: 'The prompt was blocked.')]);
    });

    it('cannot fail to submit once Pixelforge has accepted it', function () {
        GenerationAggregate::fake()
            ->given([generationRequested(), generationSubmitted()])
            ->when(fn (GenerationAggregate $generation) => $generation->submissionFailed('overloaded', 'Try again later.'))
            ->assertNothingRecorded();
    });

    it('records a submission failure only once', function () {
        GenerationAggregate::fake()
            ->given([generationRequested(), new GenerationSubmissionFailed(code: 'content_blocked', message: 'The prompt was blocked.')])
            ->when(fn (GenerationAggregate $generation) => $generation->submissionFailed('content_blocked', 'The prompt was blocked.'))
            ->assertNothingRecorded();
    });
});

describe('syncWithProvider', function () {
    it('records that the generation started processing', function () {
        GenerationAggregate::fake()
            ->given([generationRequested(), generationSubmitted()])
            ->when(fn (GenerationAggregate $generation) => $generation->syncWithProvider(processingSnapshot()))
            ->assertRecorded([generationStartedProcessing()]);
    });

    it('records a success with the cost worked out from its usage and rates', function () {
        GenerationAggregate::fake()
            ->given([generationRequested(), generationSubmitted(), generationStartedProcessing()])
            ->when(fn (GenerationAggregate $generation) => $generation->syncWithProvider(pixelforgeSnapshot('generation-succeeded')))
            ->assertRecorded([generationSucceeded()]);
    });

    it('records a failure without any cost', function () {
        GenerationAggregate::fake()
            ->given([generationRequested(), generationSubmitted(), generationStartedProcessing()])
            ->when(fn (GenerationAggregate $generation) => $generation->syncWithProvider(pixelforgeSnapshot('generation-failed')))
            ->assertRecorded([generationFailed()]);
    });

    it('goes straight to succeeded when the processing event was missed', function () {
        GenerationAggregate::fake()
            ->given([generationRequested(), generationSubmitted()])
            ->when(fn (GenerationAggregate $generation) => $generation->syncWithProvider(pixelforgeSnapshot('generation-succeeded')))
            ->assertRecorded([generationSucceeded()]);
    });

    it('takes the Pixelforge id from the webhook when it beats the POST response', function () {
        GenerationAggregate::fake()
            ->given([generationRequested()])
            ->when(fn (GenerationAggregate $generation) => $generation->syncWithProvider(processingSnapshot()))
            ->assertRecorded([generationSubmitted(), generationStartedProcessing()]);
    });

    it('ignores a queued snapshot after the generation was submitted', function () {
        GenerationAggregate::fake()
            ->given([generationRequested(), generationSubmitted()])
            ->when(fn (GenerationAggregate $generation) => $generation->syncWithProvider(pixelforgeSnapshot('generation-queued')))
            ->assertNothingRecorded();
    });

    it('ignores the same processing snapshot twice', function () {
        GenerationAggregate::fake()
            ->given([generationRequested(), generationSubmitted(), generationStartedProcessing()])
            ->when(fn (GenerationAggregate $generation) => $generation->syncWithProvider(processingSnapshot()))
            ->assertNothingRecorded();
    });

    it('ignores a processing snapshot that arrives after the success', function () {
        GenerationAggregate::fake()
            ->given([generationRequested(), generationSubmitted(), generationSucceeded()])
            ->when(fn (GenerationAggregate $generation) => $generation->syncWithProvider(processingSnapshot()))
            ->assertNothingRecorded();
    });

    it('records a success only once, so it is only ever charged once', function () {
        GenerationAggregate::fake()
            ->given([generationRequested(), generationSubmitted(), generationSucceeded()])
            ->when(fn (GenerationAggregate $generation) => $generation->syncWithProvider(pixelforgeSnapshot('generation-succeeded')))
            ->assertNothingRecorded();
    });

    it('does not let a failure overwrite a success', function () {
        GenerationAggregate::fake()
            ->given([generationRequested(), generationSubmitted(), generationSucceeded()])
            ->when(fn (GenerationAggregate $generation) => $generation->syncWithProvider(pixelforgeSnapshot('generation-failed')))
            ->assertNothingRecorded();
    });

    it('does not let a success overwrite a failure', function () {
        GenerationAggregate::fake()
            ->given([generationRequested(), generationSubmitted(), generationFailed()])
            ->when(fn (GenerationAggregate $generation) => $generation->syncWithProvider(pixelforgeSnapshot('generation-succeeded')))
            ->assertNothingRecorded();
    });

    it('records only Pixelforge’s cost when a generation we gave up on succeeds anyway', function () {
        GenerationAggregate::fake()
            ->given([generationRequested(), new GenerationSubmissionFailed(code: 'submission_failed', message: 'Gave up.')])
            ->when(fn (GenerationAggregate $generation) => $generation->syncWithProvider(pixelforgeSnapshot('generation-succeeded')))
            ->assertRecorded([
                new GenerationCostAbsorbed(
                    providerId: 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
                    usage: ['input_text_tokens' => 12, 'input_image_tokens' => 765, 'output_tokens' => 6450, 'reasoning_tokens' => 3184, 'total_tokens' => 10411],
                    rates: ['input_text_tokens' => '5.000000000', 'input_image_tokens' => '10.000000000', 'output_tokens' => '40.000000000', 'reasoning_tokens' => '12.500000000'],
                    providerCost: 305_510_000,
                    completedAt: CarbonImmutable::parse('2026-11-04T14:03:29Z'),
                ),
            ]);
    });

    it('records a late cost only once', function () {
        $absorbed = new GenerationCostAbsorbed(
            providerId: 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
            usage: [],
            rates: [],
            providerCost: 305_510_000,
            completedAt: CarbonImmutable::parse('2026-11-04T14:03:29Z'),
        );

        GenerationAggregate::fake()
            ->given([generationRequested(), new GenerationSubmissionFailed(code: 'submission_failed', message: 'Gave up.'), $absorbed])
            ->when(fn (GenerationAggregate $generation) => $generation->syncWithProvider(pixelforgeSnapshot('generation-succeeded')))
            ->assertNothingRecorded();
    });

    it('ignores anything but a success after the submission failed, since only successes are billed', function (string $fixture) {
        GenerationAggregate::fake()
            ->given([generationRequested(), new GenerationSubmissionFailed(code: 'submission_failed', message: 'Gave up.')])
            ->when(fn (GenerationAggregate $generation) => $generation->syncWithProvider(
                $fixture === 'processing' ? processingSnapshot() : pixelforgeSnapshot($fixture),
            ))
            ->assertNothingRecorded();
    })->with(['processing', 'generation-failed']);

    it('ignores a snapshot for a different Pixelforge generation', function () {
        GenerationAggregate::fake()
            ->given([generationRequested(), generationSubmitted()])
            ->when(fn (GenerationAggregate $generation) => $generation->syncWithProvider(
                pixelforgeSnapshot('generation-succeeded', ['id' => 'gen_SOMEONE_ELSES_GENERATION']),
            ))
            ->assertNothingRecorded();
    });
});
