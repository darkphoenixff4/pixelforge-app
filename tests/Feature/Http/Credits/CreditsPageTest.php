<?php

use App\Aggregates\CreditAccountAggregate;
use App\Aggregates\GenerationAggregate;
use App\Enums\CreditTransactionType;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * GET /credits shows the balance, what's held for unfinished generations, what's left
 * to spend, and the user's ledger newest first. Ledger amounts are signed by their
 * effect on what the user can spend: purchases +, holds −.
 */

beforeEach(function () {
    $this->freezeTime();
    $this->user = User::factory()->create();
});

it('shows the balance, the held credit and the ledger', function () {
    giveCredits($this->user, '10.00');
    $this->travel(1)->minute();

    $generationId = (string) Str::uuid7();
    GenerationAggregate::retrieve($generationId)
        ->request(
            userUuid: $this->user->uuid,
            prompt: 'A lighthouse on a cliff at dawn, oil painting',
            size: ImageSize::Landscape,
            quality: ImageQuality::High,
            referenceImages: [],
            expectedCost: money('0.402450000'),
            maxCost: money('0.457150000'),
        )
        ->persist();
    CreditAccountAggregate::retrieve($this->user->uuid)->hold($generationId, money('0.457150000'))->persist();

    $this->actingAs($this->user)
        ->get(route('credits.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('credits/Index')
            ->where('credits.balance', '10.000000000')
            ->where('credits.held', '0.457150000')
            ->where('credits.available', '9.542850000')
            ->has('transactions.data', 2)
            ->has('transactions.data.0', fn (Assert $row) => $row
                ->where('type', CreditTransactionType::Hold->value)
                ->where('amount', '-0.457150000')
                ->where('generation_id', $generationId)
                ->etc())
            ->has('transactions.data.1', fn (Assert $row) => $row
                ->where('type', CreditTransactionType::Purchase->value)
                ->where('amount', '10.000000000')
                ->where('generation_id', null)
                ->etc()));
});

it('shows no credit and an empty ledger for a new user', function () {
    $this->actingAs($this->user)
        ->get(route('credits.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('credits/Index')
            ->where('credits.balance', '0.000000000')
            ->where('credits.held', '0.000000000')
            ->where('credits.available', '0.000000000')
            ->has('transactions.data', 0));
});

it('shows only the user’s own ledger', function () {
    giveCredits($this->user, '5.00');
    giveCredits(User::factory()->create(), '25.00');

    $this->actingAs($this->user)
        ->get(route('credits.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('credits.balance', '5.000000000')
            ->has('transactions.data', 1)
            ->where('transactions.data.0.amount', '5.000000000'));
});

it('sends guests to the login page', function () {
    $this->get(route('credits.index'))->assertRedirect(route('login'));
});
