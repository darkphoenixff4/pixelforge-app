<?php

use App\Aggregates\CreditAccountAggregate;
use App\Enums\CreditTransactionType;
use App\Models\CreditAccount;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;
use App\Projectors\CreditAccountProjector;

/**
 * The sum of the user's ledger, which should always equal balance − held.
 */
function ledgerTotal(User $user): string
{
    return money((string) ($user->creditTransactions()->sum('amount') ?: '0'))->toDecimalString();
}

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->generation = Generation::factory()->for($this->user)->create();
});

it('opens an account and records the purchase', function () {
    CreditAccountAggregate::retrieve($this->user->uuid)
        ->purchase(money('10.00'))
        ->persist();

    $account = CreditAccount::findOrFail($this->user->id);
    $purchase = $this->user->creditTransactions()->sole();

    expect($account->balance->toDecimalString())->toBe('10.000000000')
        ->and($account->held->toDecimalString())->toBe('0.000000000')
        ->and($purchase->type)->toBe(CreditTransactionType::Purchase)
        ->and($purchase->amount->toDecimalString())->toBe('10.000000000')
        ->and($purchase->generation_id)->toBeNull();
});

it('adds up several purchases', function () {
    CreditAccountAggregate::retrieve($this->user->uuid)
        ->purchase(money('10.00'))
        ->purchase(money('5.50'))
        ->persist();

    expect(CreditAccount::findOrFail($this->user->id)->balance->toDecimalString())->toBe('15.500000000')
        ->and($this->user->creditTransactions()->count())->toBe(2);
});

it('moves the maximum cost into held without touching the balance', function () {
    CreditAccountAggregate::retrieve($this->user->uuid)
        ->purchase(money('10.00'))
        ->hold($this->generation->id, money('0.086325000'))
        ->persist();

    $account = CreditAccount::findOrFail($this->user->id);
    $hold = $this->user->creditTransactions()->where('type', CreditTransactionType::Hold)->sole();

    expect($account->balance->toDecimalString())->toBe('10.000000000')
        ->and($account->held->toDecimalString())->toBe('0.086325000')
        ->and($hold->generation_id)->toBe($this->generation->id)
        ->and($hold->amount->toDecimalString())->toBe('-0.086325000')
        ->and(ledgerTotal($this->user))->toBe('9.913675000');
});

it('charges the actual cost and clears the hold when a generation succeeds', function () {
    CreditAccountAggregate::retrieve($this->user->uuid)
        ->purchase(money('10.00'))
        ->hold($this->generation->id, money('0.086325000'))
        ->charge($this->generation->id, money('0.072250000'))
        ->persist();

    $account = CreditAccount::findOrFail($this->user->id);
    $transactions = $this->generation->creditTransactions()->get()->keyBy(fn (CreditTransaction $t) => $t->type->value);

    expect($account->balance->toDecimalString())->toBe('9.927750000')
        ->and($account->held->toDecimalString())->toBe('0.000000000')
        ->and($transactions->keys()->all())->toEqualCanonicalizing(['hold', 'charge', 'release'])
        ->and($transactions['charge']->amount->toDecimalString())->toBe('-0.072250000')
        ->and($transactions['release']->amount->toDecimalString())->toBe('0.086325000')
        ->and(ledgerTotal($this->user))->toBe('9.927750000');
});

it('gives everything back when a generation fails', function () {
    CreditAccountAggregate::retrieve($this->user->uuid)
        ->purchase(money('10.00'))
        ->hold($this->generation->id, money('0.086325000'))
        ->release($this->generation->id)
        ->persist();

    $account = CreditAccount::findOrFail($this->user->id);

    expect($account->balance->toDecimalString())->toBe('10.000000000')
        ->and($account->held->toDecimalString())->toBe('0.000000000')
        ->and($this->generation->creditTransactions()->where('type', CreditTransactionType::Charge)->exists())->toBeFalse()
        ->and(ledgerTotal($this->user))->toBe('10.000000000');
});

it('charges once when the success arrives twice in separate requests', function () {
    CreditAccountAggregate::retrieve($this->user->uuid)
        ->purchase(money('10.00'))
        ->hold($this->generation->id, money('0.086325000'))
        ->persist();

    CreditAccountAggregate::retrieve($this->user->uuid)->charge($this->generation->id, money('0.072250000'))->persist();
    CreditAccountAggregate::retrieve($this->user->uuid)->charge($this->generation->id, money('0.072250000'))->persist();

    expect(CreditAccount::findOrFail($this->user->id)->balance->toDecimalString())->toBe('9.927750000')
        ->and($this->generation->creditTransactions()->where('type', CreditTransactionType::Charge)->count())->toBe(1);
});

it('keeps each user in their own account', function () {
    $otherUser = User::factory()->create();

    CreditAccountAggregate::retrieve($this->user->uuid)->purchase(money('10.00'))->persist();
    CreditAccountAggregate::retrieve($otherUser->uuid)->purchase(money('3.00'))->persist();

    expect(CreditAccount::findOrFail($this->user->id)->balance->toDecimalString())->toBe('10.000000000')
        ->and(CreditAccount::findOrFail($otherUser->id)->balance->toDecimalString())->toBe('3.000000000')
        ->and($otherUser->creditTransactions()->count())->toBe(1);
});

it('rebuilds the same balances when the events are replayed', function () {
    CreditAccountAggregate::retrieve($this->user->uuid)
        ->purchase(money('10.00'))
        ->hold($this->generation->id, money('0.086325000'))
        ->charge($this->generation->id, money('0.072250000'))
        ->persist();

    $this->artisan('event-sourcing:replay', ['projector' => [CreditAccountProjector::class], '--force' => true])
        ->assertSuccessful();

    $account = CreditAccount::findOrFail($this->user->id);

    expect($account->balance->toDecimalString())->toBe('9.927750000')
        ->and($account->held->toDecimalString())->toBe('0.000000000')
        ->and($this->user->creditTransactions()->count())->toBe(4)
        ->and(ledgerTotal($this->user))->toBe('9.927750000');
});
