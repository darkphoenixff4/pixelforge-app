<?php

use App\Aggregates\CreditAccountAggregate;
use App\Exceptions\InsufficientCredits;
use App\StorableEvents\Credits\CreditsHeld;
use App\StorableEvents\Credits\CreditsPurchased;
use App\StorableEvents\Credits\HeldCreditsCharged;
use App\StorableEvents\Credits\HeldCreditsReleased;
use Tests\TestCase;

uses(TestCase::class);

/*
 * Amounts in events are positive integer nanodollars.
 * 10_000_000_000 = $10, 86_325_000 = $0.086325 (the factory's max cost),
 * 72_250_000 = $0.07225 (the factory's user cost).
 */

const GENERATION_ID = '019a1b2c-3d4e-7f00-8a9b-0c1d2e3f4a5b';
const OTHER_GENERATION_ID = '019a1b2c-3d4e-7f00-8a9b-0c1d2e3f4a5c';

describe('purchase', function () {
    it('records the credits bought', function () {
        CreditAccountAggregate::fake()
            ->when(fn (CreditAccountAggregate $account) => $account->purchase(money('10.00')))
            ->assertRecorded([new CreditsPurchased(amount: 10_000_000_000)]);
    });

    it('refuses an amount that is not positive', function (string $amount) {
        $account = CreditAccountAggregate::fake()->aggregateRoot();

        expect(fn () => $account->purchase(money($amount)))->toThrow(InvalidArgumentException::class)
            ->and($account->getRecordedEvents())->toBeEmpty();
    })->with(['zero' => '0', 'negative' => '-5.00']);
});

describe('hold', function () {
    it('holds the maximum cost of a generation', function () {
        CreditAccountAggregate::fake()
            ->given([new CreditsPurchased(amount: 10_000_000_000)])
            ->when(fn (CreditAccountAggregate $account) => $account->hold(GENERATION_ID, money('0.086325000')))
            ->assertRecorded([new CreditsHeld(generationId: GENERATION_ID, amount: 86_325_000)]);
    });

    it('allows holding exactly what is available', function () {
        CreditAccountAggregate::fake()
            ->given([new CreditsPurchased(amount: 86_325_000)])
            ->when(fn (CreditAccountAggregate $account) => $account->hold(GENERATION_ID, money('0.086325000')))
            ->assertRecorded([new CreditsHeld(generationId: GENERATION_ID, amount: 86_325_000)]);
    });

    it('refuses to hold more than the balance', function () {
        $account = CreditAccountAggregate::fake()
            ->given([new CreditsPurchased(amount: 86_324_999)])
            ->aggregateRoot();

        expect(fn () => $account->hold(GENERATION_ID, money('0.086325000')))->toThrow(InsufficientCredits::class)
            ->and($account->getRecordedEvents())->toHaveCount(1);
    });

    it('counts credits already held by other generations as unavailable', function () {
        $account = CreditAccountAggregate::fake()
            ->given([
                new CreditsPurchased(amount: 100_000_000),
                new CreditsHeld(generationId: OTHER_GENERATION_ID, amount: 86_325_000),
            ])
            ->aggregateRoot();

        expect(fn () => $account->hold(GENERATION_ID, money('0.086325000')))->toThrow(InsufficientCredits::class);
    });

    it('refuses to hold anything on an account that has never bought credits', function () {
        $account = CreditAccountAggregate::fake()->aggregateRoot();

        expect(fn () => $account->hold(GENERATION_ID, money('0.000000001')))->toThrow(InsufficientCredits::class);
    });

    it('ignores a second hold for the same generation', function () {
        CreditAccountAggregate::fake()
            ->given([
                new CreditsPurchased(amount: 10_000_000_000),
                new CreditsHeld(generationId: GENERATION_ID, amount: 86_325_000),
            ])
            ->when(fn (CreditAccountAggregate $account) => $account->hold(GENERATION_ID, money('0.086325000')))
            ->assertNothingRecorded();
    });

    it('frees the credits again once the hold is released', function () {
        CreditAccountAggregate::fake()
            ->given([
                new CreditsPurchased(amount: 86_325_000),
                new CreditsHeld(generationId: OTHER_GENERATION_ID, amount: 86_325_000),
                new HeldCreditsReleased(generationId: OTHER_GENERATION_ID, amount: 86_325_000),
            ])
            ->when(fn (CreditAccountAggregate $account) => $account->hold(GENERATION_ID, money('0.086325000')))
            ->assertRecorded([new CreditsHeld(generationId: GENERATION_ID, amount: 86_325_000)]);
    });
});

describe('charge', function () {
    it('charges the actual cost and then releases the hold', function () {
        CreditAccountAggregate::fake()
            ->given([
                new CreditsPurchased(amount: 10_000_000_000),
                new CreditsHeld(generationId: GENERATION_ID, amount: 86_325_000),
            ])
            ->when(fn (CreditAccountAggregate $account) => $account->charge(GENERATION_ID, money('0.072250000')))
            ->assertRecorded([
                new HeldCreditsCharged(generationId: GENERATION_ID, amount: 72_250_000),
                new HeldCreditsReleased(generationId: GENERATION_ID, amount: 86_325_000),
            ]);
    });

    it('charges only once for the same generation', function () {
        CreditAccountAggregate::fake()
            ->given([
                new CreditsPurchased(amount: 10_000_000_000),
                new CreditsHeld(generationId: GENERATION_ID, amount: 86_325_000),
                new HeldCreditsCharged(generationId: GENERATION_ID, amount: 72_250_000),
                new HeldCreditsReleased(generationId: GENERATION_ID, amount: 86_325_000),
            ])
            ->when(fn (CreditAccountAggregate $account) => $account->charge(GENERATION_ID, money('0.072250000')))
            ->assertNothingRecorded();
    });

    it('does not charge a generation that has no hold', function () {
        CreditAccountAggregate::fake()
            ->given([new CreditsPurchased(amount: 10_000_000_000)])
            ->when(fn (CreditAccountAggregate $account) => $account->charge(GENERATION_ID, money('0.072250000')))
            ->assertNothingRecorded();
    });

    it('does not charge a generation whose hold was already released', function () {
        CreditAccountAggregate::fake()
            ->given([
                new CreditsPurchased(amount: 10_000_000_000),
                new CreditsHeld(generationId: GENERATION_ID, amount: 86_325_000),
                new HeldCreditsReleased(generationId: GENERATION_ID, amount: 86_325_000),
            ])
            ->when(fn (CreditAccountAggregate $account) => $account->charge(GENERATION_ID, money('0.072250000')))
            ->assertNothingRecorded();
    });

    it('still charges when the actual cost is more than the hold', function () {
        CreditAccountAggregate::fake()
            ->given([
                new CreditsPurchased(amount: 86_325_000),
                new CreditsHeld(generationId: GENERATION_ID, amount: 86_325_000),
            ])
            ->when(fn (CreditAccountAggregate $account) => $account->charge(GENERATION_ID, money('0.090000000')))
            ->assertRecorded([
                new HeldCreditsCharged(generationId: GENERATION_ID, amount: 90_000_000),
                new HeldCreditsReleased(generationId: GENERATION_ID, amount: 86_325_000),
            ]);
    });

    it('leaves other generations on hold', function () {
        CreditAccountAggregate::fake()
            ->given([
                new CreditsPurchased(amount: 10_000_000_000),
                new CreditsHeld(generationId: GENERATION_ID, amount: 86_325_000),
                new CreditsHeld(generationId: OTHER_GENERATION_ID, amount: 86_325_000),
            ])
            ->when(function (CreditAccountAggregate $account) {
                $account->charge(GENERATION_ID, money('0.072250000'));
                $account->charge(OTHER_GENERATION_ID, money('0.072250000'));
            })
            ->assertRecorded([
                new HeldCreditsCharged(generationId: GENERATION_ID, amount: 72_250_000),
                new HeldCreditsReleased(generationId: GENERATION_ID, amount: 86_325_000),
                new HeldCreditsCharged(generationId: OTHER_GENERATION_ID, amount: 72_250_000),
                new HeldCreditsReleased(generationId: OTHER_GENERATION_ID, amount: 86_325_000),
            ]);
    });
});

describe('release', function () {
    it('releases the full hold of a failed generation', function () {
        CreditAccountAggregate::fake()
            ->given([
                new CreditsPurchased(amount: 10_000_000_000),
                new CreditsHeld(generationId: GENERATION_ID, amount: 86_325_000),
            ])
            ->when(fn (CreditAccountAggregate $account) => $account->release(GENERATION_ID))
            ->assertRecorded([new HeldCreditsReleased(generationId: GENERATION_ID, amount: 86_325_000)])
            ->assertNotRecorded(HeldCreditsCharged::class);
    });

    it('releases only once', function () {
        CreditAccountAggregate::fake()
            ->given([
                new CreditsPurchased(amount: 10_000_000_000),
                new CreditsHeld(generationId: GENERATION_ID, amount: 86_325_000),
                new HeldCreditsReleased(generationId: GENERATION_ID, amount: 86_325_000),
            ])
            ->when(fn (CreditAccountAggregate $account) => $account->release(GENERATION_ID))
            ->assertNothingRecorded();
    });

    it('does nothing after the generation was charged', function () {
        CreditAccountAggregate::fake()
            ->given([
                new CreditsPurchased(amount: 10_000_000_000),
                new CreditsHeld(generationId: GENERATION_ID, amount: 86_325_000),
                new HeldCreditsCharged(generationId: GENERATION_ID, amount: 72_250_000),
                new HeldCreditsReleased(generationId: GENERATION_ID, amount: 86_325_000),
            ])
            ->when(fn (CreditAccountAggregate $account) => $account->release(GENERATION_ID))
            ->assertNothingRecorded();
    });

    it('does nothing for a generation that was never held', function () {
        CreditAccountAggregate::fake()
            ->given([new CreditsPurchased(amount: 10_000_000_000)])
            ->when(fn (CreditAccountAggregate $account) => $account->release(GENERATION_ID))
            ->assertNothingRecorded();
    });
});
