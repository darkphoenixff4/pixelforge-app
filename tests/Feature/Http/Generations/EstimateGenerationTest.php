<?php

use App\Models\User;
use Illuminate\Support\Facades\Http;

/*
 * GET /generations/estimate prices the form as the user types. The server does the
 * pricing so it counts characters the same way the real charge will (JavaScript's
 * .length counts UTF-16 code units, not characters).
 */

beforeEach(function () {
    Http::preventStrayRequests();
    $this->pricingIsDown = false;
    Http::fake(['*/pricing' => fn ($request) => $this->pricingIsDown
        ? Http::failedConnection()($request)
        : Http::response(pixelforgeFixture('pricing'))]);

    $this->user = User::factory()->create();
});

it('returns the expected and maximum price the user would pay', function () {
    giveCredits($this->user, '10.00');

    $this->actingAs($this->user)
        ->getJson(route('generations.estimate', generationForm()))
        ->assertOk()
        ->assertExactJson([
            'expected_cost' => '0.402450000',
            'max_cost' => '0.457150000',
            'available_credit' => '10.000000000',
            'can_afford' => true,
        ]);
});

it('says when the user cannot afford the maximum price', function () {
    giveCredits($this->user, '0.457149999');

    $this->actingAs($this->user)
        ->getJson(route('generations.estimate', generationForm()))
        ->assertOk()
        ->assertJsonPath('can_afford', false)
        ->assertJsonPath('available_credit', '0.457149999');
});

it('allows an estimate without reference images', function () {
    $this->actingAs($this->user)
        ->getJson(route('generations.estimate', generationForm(['reference_images' => []])))
        ->assertOk()
        ->assertJsonPath('can_afford', false)
        ->assertJsonStructure(['expected_cost', 'max_cost', 'available_credit', 'can_afford']);
});

it('rejects a form that could not be generated', function (array $form, string $field) {
    $this->actingAs($this->user)
        ->getJson(route('generations.estimate', generationForm($form)))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'no prompt' => [['prompt' => ''], 'prompt'],
    'an unknown size' => [['size' => '512x512'], 'size'],
    'an unknown quality' => [['quality' => 'ultra'], 'quality'],
]);

it('says the price is unavailable when Pixelforge cannot be reached', function () {
    $this->pricingIsDown = true;

    $this->actingAs($this->user)
        ->getJson(route('generations.estimate', generationForm()))
        ->assertServiceUnavailable()
        ->assertJsonStructure(['message']);
});

it('rejects guests', function () {
    $this->getJson(route('generations.estimate', generationForm()))->assertUnauthorized();
});
