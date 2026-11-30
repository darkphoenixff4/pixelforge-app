<?php

use App\Enums\CreditTransactionType;
use App\Enums\ToastType;
use App\Models\CreditAccount;
use App\Models\User;

/*
 * POST /credits is "Buy credits": one of a few fixed amounts, added straight to the
 * balance (there are no real payments). It returns the user to the page they came
 * from, so buying from the Generate page keeps their form.
 */

beforeEach(function () {
    $this->user = User::factory()->create();
});

it('adds the amount to the balance and the ledger', function (int $dollars, string $expected) {
    $this->actingAs($this->user)
        ->from(route('credits.index'))
        ->post(route('credits.store'), ['amount' => $dollars])
        ->assertRedirect(route('credits.index'))
        ->assertSessionHasNoErrors();

    $purchase = $this->user->creditTransactions()->sole();

    expect(CreditAccount::findOrFail($this->user->id)->balance->toDecimalString())->toBe($expected)
        ->and($purchase->type)->toBe(CreditTransactionType::Purchase)
        ->and($purchase->amount->toDecimalString())->toBe($expected);
})->with([
    '$5' => [5, '5.000000000'],
    '$10' => [10, '10.000000000'],
    '$25' => [25, '25.000000000'],
]);

it('tells the user how much was added', function (int $dollars) {
    $this->actingAs($this->user)
        ->from(route('credits.index'))
        ->post(route('credits.store'), ['amount' => $dollars])
        ->assertInertiaFlash('toast', ['type' => ToastType::Success->value, 'message' => "Added \${$dollars} of credit."]);
})->with([5, 10, 25]);

it('says nothing was added when the amount is refused', function () {
    $this->actingAs($this->user)
        ->from(route('credits.index'))
        ->post(route('credits.store'), ['amount' => 7])
        ->assertInertiaFlashMissing('toast');
});

it('adds to what the user already has', function () {
    giveCredits($this->user, '10.00');

    $this->actingAs($this->user)->post(route('credits.store'), ['amount' => 5]);

    expect(CreditAccount::findOrFail($this->user->id)->balance->toDecimalString())->toBe('15.000000000');
});

it('returns the user to the Generate page when they bought from there', function () {
    $this->actingAs($this->user)
        ->from(route('generations.create'))
        ->post(route('credits.store'), ['amount' => 10])
        ->assertRedirect(route('generations.create'));
});

it('only sells the listed amounts', function (mixed $amount) {
    $this->actingAs($this->user)
        ->from(route('credits.index'))
        ->post(route('credits.store'), ['amount' => $amount])
        ->assertRedirect(route('credits.index'))
        ->assertSessionHasErrors('amount');

    expect($this->user->creditTransactions()->count())->toBe(0);
})->with([
    'nothing' => [null],
    'an unlisted amount' => [7],
    'zero' => [0],
    'a negative amount' => [-5],
    'a fraction' => ['10.5'],
    'not a number' => ['ten'],
]);

it('sends guests to the login page', function () {
    $this->post(route('credits.store'), ['amount' => 10])->assertRedirect(route('login'));
});
