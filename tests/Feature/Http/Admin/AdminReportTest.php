<?php

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * GET /admin/reports is for admins only. It totals the last 30 UTC days of succeeded
 * generations per day and user, and checks our provider cost for each day against
 * what Pixelforge billed (GET /v1/usage). Generations Pixelforge accepted that have
 * not finished yet are listed, since they can explain a difference for today.
 *
 * "Now" is 2026-11-02 12:00 UTC, so the report covers 2026-10-04 to 2026-11-02, and
 * the usage fixture bills $0.16908 on 2026-11-01 and nothing on 2026-11-02.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-02 12:00:00', 'UTC'));

    config(['inertia.ssr.enabled' => false]);
    Http::preventStrayRequests();
    $this->usage = pixelforgeFixture('usage');
    $this->pixelforgeIsDown = false;
    Http::fake(['*/usage*' => fn ($request) => $this->pixelforgeIsDown
        ? Http::failedConnection()($request)
        : Http::response($this->usage)]);

    $this->admin = User::factory()->admin()->create();
});

/**
 * Creates a generation that succeeded at the given UTC time with the given costs.
 */
function succeededAt(User $user, string $completedAt, string $providerCost, string $userCost): Generation
{
    return Generation::factory()->for($user)->succeeded()->create([
        'completed_at' => CarbonImmutable::parse($completedAt, 'UTC'),
        'provider_cost' => Money::fromDecimalString($providerCost),
        'user_cost' => Money::fromDecimalString($userCost),
    ]);
}

it('sends guests to the login page', function () {
    $this->get(route('admin.index'))->assertRedirect(route('login'));
});

it('is forbidden to users who are not admins', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('admin.index'))
        ->assertForbidden();
});

it('totals each user’s succeeded generations per day, newest day first', function () {
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    succeededAt($alice, '2026-11-01 09:00:00', '0.084540000', '0.105675000');
    succeededAt($alice, '2026-11-01 23:59:59', '0.084540000', '0.105675000');
    succeededAt($bob, '2026-11-02 00:00:00', '0.057800000', '0.072250000');

    $this->actingAs($this->admin)
        ->get(route('admin.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Index')
            ->has('generations.data', 2)
            ->where('generations.data.0', [
                'day' => '2026-11-02',
                'user' => ['id' => $bob->id, 'name' => $bob->name, 'email' => $bob->email],
                'generations' => 1,
                'charged' => '0.072250000',
                'provider_total' => '0.057800000',
                'profit' => '0.014450000',
            ])
            ->where('generations.data.1', [
                'day' => '2026-11-01',
                'user' => ['id' => $alice->id, 'name' => $alice->name, 'email' => $alice->email],
                'generations' => 2,
                'charged' => '0.211350000',
                'provider_total' => '0.169080000',
                'profit' => '0.042270000',
            ])
            ->where('generationTotals', [
                'generations' => 3,
                'charged' => '0.283600000',
                'provider_total' => '0.226880000',
                'profit' => '0.056720000',
            ]));
});

it('leaves out failed and unfinished generations and anything before the last 30 days', function () {
    $user = User::factory()->create();
    succeededAt($user, '2026-10-04 00:00:00', '0.057800000', '0.072250000');
    succeededAt($user, '2026-10-03 23:59:59', '0.057800000', '0.072250000');
    Generation::factory()->for($user)->failed()->create();
    Generation::factory()->for($user)->processing()->create();
    Generation::factory()->for($user)->create();

    $this->actingAs($this->admin)
        ->get(route('admin.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('generations.data', 1)
            ->where('generations.data.0.day', '2026-10-04')
            ->where('generationTotals.generations', 1)
            ->where('generationTotals.provider_total', '0.057800000'));
});

it('counts what Pixelforge billed for a generation we gave up on as cost, not as a charge', function () {
    $user = User::factory()->create();
    Generation::factory()->for($user)->failed()->create([
        'provider_id' => 'gen_LATE',
        'provider_cost' => Money::fromDecimalString('0.169080000'),
        'completed_at' => CarbonImmutable::parse('2026-11-01 09:00:00', 'UTC'),
    ]);

    $this->actingAs($this->admin)
        ->get(route('admin.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('generations.data.0', [
                'day' => '2026-11-01',
                'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email],
                'generations' => 0,
                'charged' => '0.000000000',
                'provider_total' => '0.169080000',
                'profit' => '-0.169080000',
            ])
            ->where('reconciliation.1.day', '2026-11-01')
            ->where('reconciliation.1.matches', true));
});

it('shows zero totals when nothing has succeeded', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('generations.data', 0)
            ->where('generationTotals', [
                'generations' => 0,
                'charged' => '0.000000000',
                'provider_total' => '0.000000000',
                'profit' => '0.000000000',
            ]));
});

it('asks Pixelforge for the usage of the same 30 days', function () {
    $this->actingAs($this->admin)->get(route('admin.index'))->assertOk();

    Http::assertSent(fn (Request $request) => str_ends_with(
        $request->url(),
        '/usage?start_date=2026-10-04&end_date=2026-11-02',
    ));
});

it('matches each day where our provider cost equals what Pixelforge billed', function () {
    $user = User::factory()->create();
    succeededAt($user, '2026-11-01 09:00:00', '0.084540000', '0.105675000');
    succeededAt($user, '2026-11-01 15:00:00', '0.084540000', '0.105675000');

    $this->actingAs($this->admin)
        ->get(route('admin.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('reconciliation', 2)
            ->where('reconciliation.0', [
                'day' => '2026-11-02',
                'ours' => '0.000000000',
                'pixelforge' => '0.000000000',
                'difference' => '0.000000000',
                'matches' => true,
            ])
            ->where('reconciliation.1', [
                'day' => '2026-11-01',
                'ours' => '0.169080000',
                'pixelforge' => '0.169080000',
                'difference' => '0.000000000',
                'matches' => true,
            ]));
});

it('shows how far a day is off when our provider cost differs from Pixelforge’s', function () {
    succeededAt(User::factory()->create(), '2026-11-01 09:00:00', '0.160000000', '0.200000000');

    $this->actingAs($this->admin)
        ->get(route('admin.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('reconciliation.1.day', '2026-11-01')
            ->where('reconciliation.1.ours', '0.160000000')
            ->where('reconciliation.1.difference', '0.009080000')
            ->where('reconciliation.1.matches', false));
});

it('catches a difference smaller than a hundredth of a cent', function () {
    succeededAt(User::factory()->create(), '2026-11-01 09:00:00', '0.169079999', '0.211349999');

    $this->actingAs($this->admin)
        ->get(route('admin.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('reconciliation.1.difference', '0.000000001')
            ->where('reconciliation.1.matches', false));
});

it('still shows our figures when Pixelforge cannot be reached', function () {
    $this->pixelforgeIsDown = true;
    succeededAt(User::factory()->create(), '2026-11-01 09:00:00', '0.084540000', '0.105675000');

    $this->actingAs($this->admin)
        ->get(route('admin.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('generations.data', 1)
            ->where('reconciliation', null));
});

it('lists generations Pixelforge accepted that have not finished, oldest first', function () {
    $user = User::factory()->create();
    $this->travelBack();
    $this->travelTo(CarbonImmutable::parse('2026-09-01 08:00:00', 'UTC'));
    $stuck = Generation::factory()->for($user)->processing()->create();
    $this->travelTo(CarbonImmutable::parse('2026-11-02 11:59:00', 'UTC'));
    $waiting = Generation::factory()->for($user)->submitted()->create();
    $this->travelTo(CarbonImmutable::parse('2026-11-02 12:00:00', 'UTC'));
    Generation::factory()->for($user)->create();
    Generation::factory()->for($user)->succeeded()->create();
    Generation::factory()->for($user)->failed()->create();

    $this->actingAs($this->admin)
        ->get(route('admin.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('unreconciled', 2)
            ->has('unreconciled.0', fn (Assert $row) => $row
                ->where('id', $stuck->id)
                ->where('provider_id', $stuck->provider_id)
                ->where('status', GenerationStatus::Processing->value)
                ->where('user', ['id' => $user->id, 'name' => $user->name, 'email' => $user->email])
                ->whereNot('started_at', null)
                ->etc())
            ->has('unreconciled.1', fn (Assert $row) => $row
                ->where('id', $waiting->id)
                ->where('status', GenerationStatus::Queued->value)
                ->where('started_at', null)
                ->etc()));
});
