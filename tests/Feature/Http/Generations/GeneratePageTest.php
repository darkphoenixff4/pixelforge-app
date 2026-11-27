<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * GET /generate shows the form with the user's credit, so the page can say up front
 * whether a generation is affordable. Amounts are 9-decimal strings; the page formats them.
 */

it('shows the form with the credit the user can spend', function () {
    $user = User::factory()->create();
    giveCredits($user, '10.00');

    $this->actingAs($user)
        ->get(route('generations.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('generations/Create')
            ->where('credits.balance', '10.000000000')
            ->where('credits.held', '0.000000000')
            ->where('credits.available', '10.000000000'));
});

it('shows no credit for a user who has never bought any', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('generations.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('generations/Create')
            ->where('credits.balance', '0.000000000')
            ->where('credits.held', '0.000000000')
            ->where('credits.available', '0.000000000'));
});

it('offers every size and quality Pixelforge accepts, labelled for people', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('generations.create'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('sizes', [
                ['value' => '1024x1024', 'title' => 'Square (1024x1024)'],
                ['value' => '1536x1024', 'title' => 'Landscape (1536x1024)'],
                ['value' => '1024x1536', 'title' => 'Portrait (1024x1536)'],
            ])
            ->where('qualities', [
                ['value' => 'low', 'title' => 'Low'],
                ['value' => 'medium', 'title' => 'Medium'],
                ['value' => 'high', 'title' => 'High'],
            ]));
});

it('starts the form on a square image at medium quality', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('generations.create'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('defaults.size', '1024x1024')
            ->where('defaults.quality', 'medium'));
});

it('sends guests to the login page', function () {
    $this->get(route('generations.create'))->assertRedirect(route('login'));
});
