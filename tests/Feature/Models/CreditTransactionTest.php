<?php

use App\Enums\CreditTransactionType;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;

it('never records the same kind of transaction twice for one generation', function (string $state) {
    $generation = Generation::factory()->create();
    CreditTransaction::factory()->{$state}($generation)->create();

    CreditTransaction::factory()->{$state}($generation)->create();
})->throws(UniqueConstraintViolationException::class)->with(['hold', 'charge', 'release']);

it('records a hold, charge and release for the same generation', function () {
    $generation = Generation::factory()->create();

    CreditTransaction::factory()->hold($generation)->create();
    CreditTransaction::factory()->charge($generation)->create();
    CreditTransaction::factory()->release($generation)->create();

    expect($generation->creditTransactions()->pluck('type')->all())
        ->toEqualCanonicalizing([CreditTransactionType::Hold, CreditTransactionType::Charge, CreditTransactionType::Release]);
});

it('allows any number of purchases, which have no generation', function () {
    $user = User::factory()->create();

    CreditTransaction::factory()->count(3)->for($user)->create();

    expect($user->creditTransactions()->where('type', CreditTransactionType::Purchase)->count())->toBe(3);
});

it('stores negative amounts exactly', function () {
    $transaction = CreditTransaction::factory()->create([
        'type' => CreditTransactionType::Charge,
        'amount' => Money::fromDecimalString('-0.072250000'),
    ]);

    $reloaded = CreditTransaction::findOrFail($transaction->id);

    expect($reloaded->amount->toDecimalString())->toBe('-0.072250000')
        ->and($reloaded->type)->toBe(CreditTransactionType::Charge);
});

it('uses a UUID primary key', function () {
    expect(CreditTransaction::factory()->create()->id)->toBeUuid();
});

it('links a generation transaction to the generation owner', function () {
    $generation = Generation::factory()->create();

    $transaction = CreditTransaction::factory()->charge($generation)->create();

    expect($transaction->generation->is($generation))->toBeTrue()
        ->and($transaction->user->is($generation->user))->toBeTrue();
});

it('creates its own generation for the same user when none is given', function () {
    $transaction = CreditTransaction::factory()->hold()->create();

    expect($transaction->generation)->not->toBeNull()
        ->and($transaction->generation->user_id)->toBe($transaction->user_id);
});
