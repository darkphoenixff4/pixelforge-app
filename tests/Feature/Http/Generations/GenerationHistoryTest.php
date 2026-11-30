<?php

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use App\Support\Money;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * GET /generations lists the user's own generations, newest first, as a paginator
 * (generations.data). Prices are what the user pays, never what Pixelforge charged us.
 */

beforeEach(function () {
    $this->user = User::factory()->create();
});

it('lists only the user’s own generations, newest first', function () {
    $older = Generation::factory()->for($this->user)->create(['created_at' => now()->subHour()]);
    $newer = Generation::factory()->for($this->user)->create(['created_at' => now()]);
    Generation::factory()->for(User::factory())->create();

    $this->actingAs($this->user)
        ->get(route('generations.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('generations/Index')
            ->has('generations.data', 2)
            ->where('generations.data.0.id', $newer->id)
            ->where('generations.data.1.id', $older->id));
});

it('shows a waiting generation with its estimate', function () {
    $generation = Generation::factory()->for($this->user)->create([
        'prompt' => 'A lighthouse on a cliff at dawn, oil painting',
        'expected_cost' => Money::fromDecimalString('0.402450000'),
    ]);

    $this->actingAs($this->user)
        ->get(route('generations.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('generations.data.0', fn (Assert $item) => $item
                ->where('id', $generation->id)
                ->where('status', GenerationStatus::Queued->value)
                ->where('prompt', 'A lighthouse on a cliff at dawn, oil painting')
                ->where('expected_cost', '0.402450000')
                ->where('user_cost', null)
                ->where('image_url', null)
                ->where('error_message', null)
                ->where('submission_retries', 0)
                ->where('submission_delay_code', null)
                ->missing('provider_cost')
                ->missing('provider_id')
                ->etc()));
});

it('shows that Pixelforge is busy and how many times submitting has been retried', function () {
    Generation::factory()->for($this->user)->create([
        'submission_retries' => 3,
        'submission_delay_code' => 'overloaded',
    ]);

    $this->actingAs($this->user)
        ->get(route('generations.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('generations.data.0', fn (Assert $item) => $item
                ->where('status', GenerationStatus::Queued->value)
                ->where('submission_retries', 3)
                ->where('submission_delay_code', 'overloaded')
                ->etc()));
});

it('shows a finished generation with its image and what the user paid', function () {
    $generation = Generation::factory()->for($this->user)->succeeded()->create();

    $this->actingAs($this->user)
        ->get(route('generations.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('generations.data.0', fn (Assert $item) => $item
                ->where('status', GenerationStatus::Succeeded->value)
                ->where('user_cost', '0.072250000')
                ->where('image_url', $generation->image_url)
                ->where('image_expired', false)
                ->missing('provider_cost')
                ->etc()));
});

it('hides the image link once Pixelforge’s link has expired', function () {
    Generation::factory()->for($this->user)->succeeded()->create([
        'image_url_expires_at' => now()->subMinute(),
    ]);

    $this->actingAs($this->user)
        ->get(route('generations.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('generations.data.0.image_url', null)
            ->where('generations.data.0.image_expired', true));
});

it('shows why a generation failed and that it cost nothing', function () {
    Generation::factory()->for($this->user)->failed()->create();

    $this->actingAs($this->user)
        ->get(route('generations.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('generations.data.0', fn (Assert $item) => $item
                ->where('status', GenerationStatus::Failed->value)
                ->where('error_message', 'The model could not produce an image for this prompt.')
                ->where('user_cost', null)
                ->etc()));
});

it('shows an empty history for a new user', function () {
    $this->actingAs($this->user)
        ->get(route('generations.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('generations/Index')
            ->has('generations.data', 0));
});

it('sends guests to the login page', function () {
    $this->get(route('generations.index'))->assertRedirect(route('login'));
});
