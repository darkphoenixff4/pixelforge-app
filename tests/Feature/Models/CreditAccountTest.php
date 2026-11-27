<?php

use App\Models\CreditAccount;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;

it('allows only one account per user', function () {
    $user = User::factory()->create();
    CreditAccount::factory()->for($user)->create();

    CreditAccount::factory()->for($user)->create();
})->throws(UniqueConstraintViolationException::class);

it('starts with a zero balance and nothing held', function () {
    $user = User::factory()->create();

    CreditAccount::create(['user_id' => $user->id]);

    $account = CreditAccount::findOrFail($user->id);
    expect($account->balance->isZero())->toBeTrue()
        ->and($account->held->isZero())->toBeTrue();
});

it('is keyed by user id', function () {
    $account = CreditAccount::factory()->create();

    expect($account->getKey())->toBe($account->user_id)
        ->and(CreditAccount::find($account->user_id)?->is($account))->toBeTrue();
});

it('saves changes even though the table has no id or timestamps', function () {
    $account = CreditAccount::factory()->withBalance('10.00')->create();

    $account->update([
        'balance' => $account->balance->minus(Money::fromDecimalString('0.072250000')),
        'held' => Money::fromDecimalString('0.086325000'),
    ]);

    $reloaded = CreditAccount::findOrFail($account->user_id);
    expect($reloaded->balance->toDecimalString())->toBe('9.927750000')
        ->and($reloaded->held->toDecimalString())->toBe('0.086325000');
});

it('is reachable from its user', function () {
    $account = CreditAccount::factory()->create();

    expect($account->user->creditAccount->is($account))->toBeTrue();
});
