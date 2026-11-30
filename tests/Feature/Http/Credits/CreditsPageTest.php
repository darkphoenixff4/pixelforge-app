<?php

use App\Aggregates\CreditAccountAggregate;
use App\Aggregates\GenerationAggregate;
use App\Enums\CreditTransactionType;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Enums\LedgerView;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * GET /credits shows the balance, what's held for unfinished generations, what's left
 * to spend, and the user's ledger newest first. Ledger amounts are signed by their
 * effect on what the user can spend: purchases +, holds −.
 *
 * The ledger has two views. "balance" (the default) lists purchases and charges, the
 * rows that move the balance. "available" adds holds and releases. Each row carries the
 * running total of its view, so the newest row matches the summary above the ledger.
 */

beforeEach(function () {
    $this->freezeTime();
    $this->user = User::factory()->create();
});

/**
 * Requests a lighthouse generation for the user and holds $0.45715 of credit for it.
 */
function holdCreditsForLighthouse(User $user): string
{
    $generationId = (string) Str::uuid7();
    GenerationAggregate::retrieve($generationId)
        ->request(
            userUuid: $user->uuid,
            prompt: 'A lighthouse on a cliff at dawn, oil painting',
            size: ImageSize::Landscape,
            quality: ImageQuality::High,
            referenceImages: [],
            expectedCost: money('0.402450000'),
            maxCost: money('0.457150000'),
        )
        ->persist();
    CreditAccountAggregate::retrieve($user->uuid)->hold($generationId, money('0.457150000'))->persist();

    return $generationId;
}

it('shows the balance, the held credit and every ledger row in the available view', function () {
    giveCredits($this->user, '10.00');
    $this->travel(1)->minute();
    $generationId = holdCreditsForLighthouse($this->user);

    $response = $this->actingAs($this->user)->get(route('credits.index', ['view' => LedgerView::Available->value]));

    $response
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('credits/Index')
            ->where('view', LedgerView::Available->value)
            ->where('credits.balance', '10.000000000')
            ->where('credits.held', '0.457150000')
            ->where('credits.available', '9.542850000')
            ->has('transactions.data', 2)
            ->has('transactions.data.0', fn (Assert $row) => $row
                ->where('type', CreditTransactionType::Hold->value)
                ->where('amount', '-0.457150000')
                ->where('running_total', '9.542850000')
                ->where('generation_id', $generationId)
                ->etc())
            ->has('transactions.data.1', fn (Assert $row) => $row
                ->where('type', CreditTransactionType::Purchase->value)
                ->where('amount', '10.000000000')
                ->where('running_total', '10.000000000')
                ->where('generation_id', null)
                ->etc()));
});

it('shows only purchases and charges, totalling to the balance, in the default balance view', function () {
    giveCredits($this->user, '10.00');
    $this->travel(1)->minute();
    $generationId = holdCreditsForLighthouse($this->user);
    $this->travel(1)->minute();
    CreditAccountAggregate::retrieve($this->user->uuid)->charge($generationId, money('0.402450000'))->persist();

    $response = $this->actingAs($this->user)->get(route('credits.index'));

    $response
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('view', LedgerView::Balance->value)
            ->where('credits.balance', '9.597550000')
            ->has('transactions.data', 2)
            ->has('transactions.data.0', fn (Assert $row) => $row
                ->where('type', CreditTransactionType::Charge->value)
                ->where('amount', '-0.402450000')
                ->where('running_total', '9.597550000')
                ->etc())
            ->has('transactions.data.1', fn (Assert $row) => $row
                ->where('type', CreditTransactionType::Purchase->value)
                ->where('running_total', '10.000000000')
                ->etc()));
});

it('totals a settled generation to the available credit in the available view', function () {
    giveCredits($this->user, '10.00');
    $this->travel(1)->minute();
    $generationId = holdCreditsForLighthouse($this->user);
    $this->travel(1)->minute();
    CreditAccountAggregate::retrieve($this->user->uuid)->charge($generationId, money('0.402450000'))->persist();

    $response = $this->actingAs($this->user)->get(route('credits.index', ['view' => LedgerView::Available->value]));

    $response
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('credits.available', '9.597550000')
            ->has('transactions.data', 4)
            ->where('transactions.data.0.type', CreditTransactionType::Release->value)
            ->where('transactions.data.0.running_total', '9.597550000')
            ->where('transactions.data.1.type', CreditTransactionType::Charge->value)
            ->where('transactions.data.1.running_total', '9.140400000')
            ->where('transactions.data.2.type', CreditTransactionType::Hold->value)
            ->where('transactions.data.2.running_total', '9.542850000')
            ->where('transactions.data.3.type', CreditTransactionType::Purchase->value)
            ->where('transactions.data.3.running_total', '10.000000000'));
});

it('counts rows from earlier pages in the running total', function () {
    foreach (range(1, 16) as $purchase) {
        giveCredits($this->user, '1.00');
        $this->travel(1)->minute();
    }

    $firstPage = $this->actingAs($this->user)->get(route('credits.index'));
    $secondPage = $this->actingAs($this->user)->get(route('credits.index', ['page' => 2]));

    $firstPage->assertInertia(fn (Assert $page) => $page
        ->has('transactions.data', 15)
        ->where('transactions.data.0.running_total', '16.000000000')
        ->where('transactions.data.14.running_total', '2.000000000'));
    $secondPage->assertInertia(fn (Assert $page) => $page
        ->has('transactions.data', 1)
        ->where('transactions.data.0.running_total', '1.000000000'));
});

it('keeps the selected view in the pagination links', function () {
    foreach (range(1, 16) as $purchase) {
        giveCredits($this->user, '1.00');
        $this->travel(1)->minute();
    }

    $response = $this->actingAs($this->user)->get(route('credits.index', ['view' => LedgerView::Available->value]));

    $response->assertInertia(fn (Assert $page) => $page
        ->where('transactions.links.next', route('credits.index', ['view' => LedgerView::Available->value, 'page' => 2])));
});

it('falls back to the balance view for an unknown view', function () {
    $response = $this->actingAs($this->user)->get(route('credits.index', ['view' => 'everything']));

    $response
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('view', LedgerView::Balance->value));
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
            ->where('transactions.data.0.amount', '5.000000000')
            ->where('transactions.data.0.running_total', '5.000000000'));
});

it('sends guests to the login page', function () {
    $this->get(route('credits.index'))->assertRedirect(route('login'));
});
