<?php

use App\Aggregates\CreditAccountAggregate;
use App\Aggregates\GenerationAggregate;
use App\Enums\CreditTransactionType;
use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Jobs\SubmitGenerationJob;
use App\Models\CreditAccount;
use App\Models\Generation;
use App\Models\User;
use App\Reactors\SettleCreditsReactor;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Spatie\EventSourcing\Facades\Projectionist;

/*
 * generations:reconcile asks Pixelforge about generations it has accepted but we
 * haven't heard about for 2 minutes, in case their webhooks never arrived. It also
 * gives up on generations Pixelforge never accepted after 15 minutes (longer than the
 * submit job's 10 minutes of retries), in case the job was lost, so their credits
 * aren't held forever.
 *
 * Each generation holds $0.46734375 on a $10 account. The generation-succeeded
 * fixture bills the user $0.3818875.
 */

/**
 * A held generation, accepted by Pixelforge as $providerId unless $providerId is null.
 */
function generationToReconcile(User $user, ?string $providerId): Generation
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

    if ($providerId !== null) {
        $aggregate->submitted(pixelforgeSnapshot('generation-queued', ['id' => $providerId]))->persist();
    }

    return Generation::findOrFail($aggregate->uuid());
}

/**
 * What Pixelforge returns for GET /generations/{$providerId}.
 *
 * @param  array<string, mixed>  $overrides
 */
function pixelforgeReports(string $providerId, string $fixture, array $overrides = []): void
{
    Http::fake(["*/generations/{$providerId}" => Http::response([
        ...pixelforgeFixture($fixture),
        'id' => $providerId,
        ...$overrides,
    ])]);
}

function chargesOn(Generation $generation): int
{
    return $generation->creditTransactions()->where('type', CreditTransactionType::Charge)->count();
}

beforeEach(function () {
    Http::preventStrayRequests();
    $this->freezeTime();

    $this->user = User::factory()->create();
    CreditAccountAggregate::retrieve($this->user->uuid)->purchase(money('10.00'))->persist();
});

it('charges a generation that finished without its webhook arriving', function () {
    $generation = generationToReconcile($this->user, 'gen_RECONCILE_A');
    pixelforgeReports('gen_RECONCILE_A', 'generation-succeeded');
    $this->travel(3)->minutes();

    $this->artisan('generations:reconcile')->assertSuccessful();

    $generation = $generation->fresh();
    $account = CreditAccount::findOrFail($this->user->id);

    expect($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->user_cost->toDecimalString())->toBe('0.381887500')
        ->and($account->balance->toDecimalString())->toBe('9.618112500')
        ->and($account->held->toDecimalString())->toBe('0.000000000')
        ->and(chargesOn($generation))->toBe(1);
});

it('frees the credits of a generation that failed without its webhook arriving', function () {
    $generation = generationToReconcile($this->user, 'gen_RECONCILE_A');
    pixelforgeReports('gen_RECONCILE_A', 'generation-failed');
    $this->travel(3)->minutes();

    $this->artisan('generations:reconcile')->assertSuccessful();

    $account = CreditAccount::findOrFail($this->user->id);

    expect($generation->fresh()->status)->toBe(GenerationStatus::Failed)
        ->and($account->balance->toDecimalString())->toBe('10.000000000')
        ->and($account->held->toDecimalString())->toBe('0.000000000');
});

it('moves a queued generation to processing when Pixelforge has started it', function () {
    $generation = generationToReconcile($this->user, 'gen_RECONCILE_A');
    pixelforgeReports('gen_RECONCILE_A', 'generation-queued', [
        'status' => 'processing',
        'started_at' => '2026-11-04T14:03:13Z',
    ]);
    $this->travel(3)->minutes();

    $this->artisan('generations:reconcile')->assertSuccessful();

    expect($generation->fresh()->status)->toBe(GenerationStatus::Processing);
});

it('also checks a generation stuck in processing', function () {
    $generation = generationToReconcile($this->user, 'gen_RECONCILE_A');
    GenerationAggregate::retrieve($generation->id)
        ->syncWithProvider(pixelforgeSnapshot('generation-queued', [
            'id' => 'gen_RECONCILE_A',
            'status' => 'processing',
            'started_at' => '2026-11-04T14:03:13Z',
        ]))
        ->persist();
    pixelforgeReports('gen_RECONCILE_A', 'generation-succeeded');
    $this->travel(3)->minutes();

    $this->artisan('generations:reconcile')->assertSuccessful();

    expect($generation->fresh()->status)->toBe(GenerationStatus::Succeeded);
});

it('changes nothing while Pixelforge is still working on it', function () {
    $generation = generationToReconcile($this->user, 'gen_RECONCILE_A');
    pixelforgeReports('gen_RECONCILE_A', 'generation-queued');
    $this->travel(3)->minutes();

    $this->artisan('generations:reconcile')->assertSuccessful();

    expect($generation->fresh()->status)->toBe(GenerationStatus::Queued)
        ->and(CreditAccount::findOrFail($this->user->id)->held->toDecimalString())->toBe('0.467343750');
    Http::assertSentCount(1);
});

it('charges only once however many times it runs', function () {
    $generation = generationToReconcile($this->user, 'gen_RECONCILE_A');
    pixelforgeReports('gen_RECONCILE_A', 'generation-succeeded');
    $this->travel(3)->minutes();

    $this->artisan('generations:reconcile')->assertSuccessful();
    $this->travel(3)->minutes();
    $this->artisan('generations:reconcile')->assertSuccessful();

    expect(chargesOn($generation))->toBe(1)
        ->and(CreditAccount::findOrFail($this->user->id)->balance->toDecimalString())->toBe('9.618112500');
});

it('leaves alone generations it does not need to check', function () {
    generationToReconcile($this->user, null);

    $finished = generationToReconcile($this->user, 'gen_RECONCILE_DONE');
    GenerationAggregate::retrieve($finished->id)
        ->syncWithProvider(pixelforgeSnapshot('generation-succeeded', ['id' => 'gen_RECONCILE_DONE']))
        ->persist();

    $this->travel(3)->minutes();
    generationToReconcile($this->user, 'gen_RECONCILE_RECENT');
    $this->travel(1)->minute();

    $this->artisan('generations:reconcile')->assertSuccessful();

    Http::assertNothingSent();
});

it('checks a generation exactly 2 minutes after the last news', function () {
    generationToReconcile($this->user, 'gen_RECONCILE_A');
    pixelforgeReports('gen_RECONCILE_A', 'generation-queued');
    $this->travel(2)->minutes();

    $this->artisan('generations:reconcile')->assertSuccessful();

    Http::assertSentCount(1);
});

it('carries on with the others when Pixelforge cannot answer for one', function (Closure $fakeFailure) {
    $unlucky = generationToReconcile($this->user, 'gen_RECONCILE_A');
    $lucky = generationToReconcile($this->user, 'gen_RECONCILE_B');
    $fakeFailure();
    pixelforgeReports('gen_RECONCILE_B', 'generation-succeeded');
    $this->travel(3)->minutes();

    $this->artisan('generations:reconcile')->assertSuccessful();

    expect($unlucky->fresh()->status)->toBe(GenerationStatus::Queued)
        ->and($lucky->fresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and(chargesOn($lucky))->toBe(1);
})->with([
    'overloaded' => fn () => Http::fake(['*/generations/gen_RECONCILE_A' => Http::response(
        ['error' => ['type' => 'api_error', 'code' => 'overloaded', 'message' => 'Try again.']],
        503,
        ['Retry-After' => '2'],
    )]),
    'connection failure' => fn () => Http::fake(['*/generations/gen_RECONCILE_A' => Http::failedConnection()]),
]);

it('runs every minute without overlapping itself', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'generations:reconcile'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('* * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});

describe('generations Pixelforge never accepted', function () {
    it('gives up after 15 minutes and gives the credits back', function () {
        $generation = generationToReconcile($this->user, null);
        $this->travel(15)->minutes();

        $this->artisan('generations:reconcile')->assertSuccessful();

        $generation = $generation->fresh();
        $account = CreditAccount::findOrFail($this->user->id);

        expect($generation->status)->toBe(GenerationStatus::Failed)
            ->and($generation->error_code)->toBe('submission_failed')
            ->and($generation->error_message)->toBe(SubmitGenerationJob::GAVE_UP_MESSAGE)
            ->and($account->balance->toDecimalString())->toBe('10.000000000')
            ->and($account->held->toDecimalString())->toBe('0.000000000');
    });

    it('leaves one alone while the submit job may still be retrying', function () {
        $generation = generationToReconcile($this->user, null);
        $this->travel(14)->minutes();

        $this->artisan('generations:reconcile')->assertSuccessful();

        expect($generation->fresh()->status)->toBe(GenerationStatus::Queued)
            ->and(CreditAccount::findOrFail($this->user->id)->held->toDecimalString())->toBe('0.467343750');
    });

    it('counts the 15 minutes from the request, not from the latest retry', function () {
        $generation = generationToReconcile($this->user, null);
        $this->travel(14)->minutes();
        GenerationAggregate::retrieve($generation->id)->submissionDelayed('overloaded')->persist();
        $this->travel(1)->minute();

        $this->artisan('generations:reconcile')->assertSuccessful();

        expect($generation->fresh()->status)->toBe(GenerationStatus::Failed);
    });

    it('does not give up on a generation Pixelforge has accepted', function () {
        $generation = generationToReconcile($this->user, 'gen_RECONCILE_A');
        pixelforgeReports('gen_RECONCILE_A', 'generation-queued');
        $this->travel(16)->minutes();

        $this->artisan('generations:reconcile')->assertSuccessful();

        expect($generation->fresh()->status)->toBe(GenerationStatus::Queued)
            ->and($generation->fresh()->error_code)->toBeNull()
            ->and(CreditAccount::findOrFail($this->user->id)->held->toDecimalString())->toBe('0.467343750');
    });
});

/*
 * Credits are settled by the queued settle-credits reactor. If its job fails for good,
 * the generation is finished but its hold stays open, so reconcile settles any finished
 * generation with a hold and no release once its outcome is 5 minutes old. The
 * generation-succeeded fixture bills the user $0.3818875 against the $0.46734375 hold.
 */
describe('finished generations whose credits were never settled', function () {
    /**
     * Records Pixelforge's final state for the generation with the reactor switched off,
     * as if its queued job had failed.
     */
    function finishWithoutSettling(Generation $generation, string $fixture): void
    {
        Projectionist::withoutEventHandler(SettleCreditsReactor::class);

        GenerationAggregate::retrieve($generation->id)
            ->syncWithProvider(pixelforgeSnapshot($fixture, ['id' => $generation->provider_id]))
            ->persist();
    }

    function transactionsOn(Generation $generation, CreditTransactionType $type): int
    {
        return $generation->creditTransactions()->where('type', $type)->count();
    }

    beforeEach(function () {
        $this->finished = generationToReconcile($this->user, 'gen_SETTLE_A');
    });

    it('charges a succeeded generation once and releases its hold', function () {
        finishWithoutSettling($this->finished, 'generation-succeeded');
        $this->travel(6)->minutes();

        $this->artisan('generations:reconcile')->assertSuccessful();

        $account = CreditAccount::findOrFail($this->user->id);

        expect(transactionsOn($this->finished, CreditTransactionType::Charge))->toBe(1)
            ->and(transactionsOn($this->finished, CreditTransactionType::Release))->toBe(1)
            ->and($account->balance->toDecimalString())->toBe('9.618112500')
            ->and($account->held->toDecimalString())->toBe('0.000000000');
    });

    it('releases the hold of a failed generation without charging', function () {
        finishWithoutSettling($this->finished, 'generation-failed');
        $this->travel(6)->minutes();

        $this->artisan('generations:reconcile')->assertSuccessful();

        $account = CreditAccount::findOrFail($this->user->id);

        expect(transactionsOn($this->finished, CreditTransactionType::Charge))->toBe(0)
            ->and(transactionsOn($this->finished, CreditTransactionType::Release))->toBe(1)
            ->and($account->balance->toDecimalString())->toBe('10.000000000')
            ->and($account->held->toDecimalString())->toBe('0.000000000');
    });

    it('leaves a generation alone while the reactor may still settle it', function () {
        finishWithoutSettling($this->finished, 'generation-succeeded');
        $this->travel(4)->minutes();

        $this->artisan('generations:reconcile')->assertSuccessful();

        expect(transactionsOn($this->finished, CreditTransactionType::Charge))->toBe(0)
            ->and(CreditAccount::findOrFail($this->user->id)->held->toDecimalString())->toBe('0.467343750');
    });

    it('does not touch a generation the reactor already settled', function () {
        GenerationAggregate::retrieve($this->finished->id)
            ->syncWithProvider(pixelforgeSnapshot('generation-succeeded', ['id' => 'gen_SETTLE_A']))
            ->persist();
        $this->travel(6)->minutes();
        $before = $this->finished->creditTransactions()->count();

        $this->artisan('generations:reconcile')->assertSuccessful();

        expect($this->finished->creditTransactions()->count())->toBe($before)
            ->and(transactionsOn($this->finished, CreditTransactionType::Charge))->toBe(1)
            ->and(CreditAccount::findOrFail($this->user->id)->balance->toDecimalString())->toBe('9.618112500');
    });

    it('charges only once when it runs again', function () {
        finishWithoutSettling($this->finished, 'generation-succeeded');
        $this->travel(6)->minutes();

        $this->artisan('generations:reconcile')->assertSuccessful();
        $this->artisan('generations:reconcile')->assertSuccessful();

        expect(transactionsOn($this->finished, CreditTransactionType::Charge))->toBe(1)
            ->and(CreditAccount::findOrFail($this->user->id)->balance->toDecimalString())->toBe('9.618112500');
    });
});
