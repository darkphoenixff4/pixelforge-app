<?php

use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Enums\ToastType;
use App\Jobs\SubmitGenerationJob;
use App\Models\CreditAccount;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/*
 * POST /generations validates the form, then hands it to CreateGeneration, which holds
 * the maximum price and queues the submission. The user lands on History.
 */

beforeEach(function () {
    Http::preventStrayRequests();
    $this->pricingIsDown = false;
    Http::fake(['*/pricing' => fn ($request) => $this->pricingIsDown
        ? Http::failedConnection()($request)
        : Http::response(pixelforgeFixture('pricing'))]);
    Queue::fake([SubmitGenerationJob::class]);

    $this->user = User::factory()->create();
});

function expectNothingGenerated(): void
{
    expect(Generation::count())->toBe(0);
    Queue::assertNothingPushed();
}

it('creates the generation, holds its maximum price and shows the history', function () {
    giveCredits($this->user, '10.00');

    $this->actingAs($this->user)
        ->post(route('generations.store'), generationForm())
        ->assertRedirect(route('generations.index'))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => ToastType::Success->value, 'message' => 'Submitted prompt for your image.']);

    $generation = Generation::sole();

    expect($generation->user_id)->toBe($this->user->id)
        ->and($generation->status)->toBe(GenerationStatus::Queued)
        ->and($generation->prompt)->toBe('A lighthouse on a cliff at dawn, oil painting')
        ->and($generation->size)->toBe(ImageSize::Landscape)
        ->and($generation->quality)->toBe(ImageQuality::High)
        ->and($generation->reference_images)->toBe(['https://example.com/style.png'])
        ->and($generation->max_cost->toDecimalString())->toBe('0.457150000')
        ->and(CreditAccount::findOrFail($this->user->id)->held->toDecimalString())->toBe('0.457150000');
    Queue::assertPushed(SubmitGenerationJob::class, fn (SubmitGenerationJob $job) => $job->generationId === $generation->id);
});

it('accepts a generation without reference images', function () {
    giveCredits($this->user, '10.00');

    $form = generationForm();
    unset($form['reference_images']);

    $this->actingAs($this->user)
        ->post(route('generations.store'), $form)
        ->assertRedirect(route('generations.index'));

    expect(Generation::sole()->reference_images)->toBe([]);
});

it('accepts a prompt of 4000 characters, however many bytes they take', function () {
    giveCredits($this->user, '10.00');

    $this->actingAs($this->user)
        ->post(route('generations.store'), generationForm(['prompt' => str_repeat('é', 4000)]))
        ->assertSessionHasNoErrors();

    expect(Generation::count())->toBe(1);
});

it('sends the user back to the form when they cannot afford it', function () {
    giveCredits($this->user, '0.457149999');

    $this->actingAs($this->user)
        ->from(route('generations.create'))
        ->post(route('generations.store'), generationForm())
        ->assertRedirect(route('generations.create'))
        ->assertSessionHasErrors('credits')
        ->assertInertiaFlash('toast', ['type' => ToastType::Error->value, 'message' => 'Cost is more than the current account balance']);

    expectNothingGenerated();
});

it('sends the user back to the form when Pixelforge cannot price it', function () {
    giveCredits($this->user, '10.00');
    $this->pricingIsDown = true;

    $this->actingAs($this->user)
        ->from(route('generations.create'))
        ->post(route('generations.store'), generationForm())
        ->assertRedirect(route('generations.create'))
        ->assertSessionHasErrors('pricing')
        ->assertInertiaFlash('toast', ['type' => ToastType::Error->value, 'message' => 'Unable to connect to Pixelforge momentarily.']);

    expectNothingGenerated();
    expect(CreditAccount::findOrFail($this->user->id)->held->toDecimalString())->toBe('0.000000000');
});

it('rejects a form that could not be generated', function (array $form, string $field) {
    giveCredits($this->user, '10.00');

    $this->actingAs($this->user)
        ->from(route('generations.create'))
        ->post(route('generations.store'), generationForm($form))
        ->assertRedirect(route('generations.create'))
        ->assertSessionHasErrors($field);

    expectNothingGenerated();
})->with([
    'no prompt' => [['prompt' => ''], 'prompt'],
    'a prompt of 4001 characters' => [['prompt' => str_repeat('a', 4001)], 'prompt'],
    'no size' => [['size' => null], 'size'],
    'an unknown size' => [['size' => '512x512'], 'size'],
    'no quality' => [['quality' => null], 'quality'],
    'an unknown quality' => [['quality' => 'ultra'], 'quality'],
    'reference images that are not a list' => [['reference_images' => 'https://example.com/style.png'], 'reference_images'],
    'more than 4 reference images' => [['reference_images' => array_fill(0, 5, 'https://example.com/style.png')], 'reference_images'],
    'a reference image that is not a URL' => [['reference_images' => ['not a url']], 'reference_images.0'],
    'an ftp reference image' => [['reference_images' => ['ftp://example.com/style.png']], 'reference_images.0'],
    'a javascript reference image' => [['reference_images' => ['javascript:alert(1)']], 'reference_images.0'],
]);

it('accepts up to 4 http or https reference images', function () {
    giveCredits($this->user, '10.00');

    $this->actingAs($this->user)
        ->post(route('generations.store'), generationForm(['reference_images' => [
            'https://example.com/a.png',
            'http://example.com/b.png',
            'https://example.com/c.png',
            'https://example.com/d.png',
        ]]))
        ->assertSessionHasNoErrors();

    expect(Generation::sole()->reference_images)->toHaveCount(4);
});

it('sends guests to the login page', function () {
    $this->post(route('generations.store'), generationForm())->assertRedirect(route('login'));

    expectNothingGenerated();
});
