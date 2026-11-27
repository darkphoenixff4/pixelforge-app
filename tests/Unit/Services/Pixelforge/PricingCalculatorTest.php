<?php

use App\Data\GenerationData;
use App\Data\PricingData;
use App\Data\TokenRateData;
use App\Data\TokenUsageData;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Services\Pixelforge\PricingCalculator;
use App\Support\Money;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->pricing = PricingData::from(pixelforgeFixture('pricing'));

    $this->calculator = new PricingCalculator(markupPercent: 25);
});

it('calculates the provider cost of the docs succeeded example', function () {
    $usage = TokenUsageData::from([
        'input_text_tokens' => 12,
        'input_image_tokens' => 765,
        'output_tokens' => 6450,
        'reasoning_tokens' => 3184,
        'total_tokens' => 10411,
    ]);

    $cost = $this->calculator->providerCost($usage, $this->pricing->rates);

    expect($cost->toDecimalString())->toBe('0.305510000');
});

it('prices a succeeded generation from its own usage and rates', function () {
    $generation = GenerationData::from(pixelforgeFixture('generation-succeeded'));

    $cost = $this->calculator->providerCost($generation->usage, $generation->rates);

    expect($cost->toDecimalString())->toBe('0.305510000');
});

it('bills at the rates it is given rather than current pricing', function () {
    $usage = TokenUsageData::from([
        'input_text_tokens' => 0,
        'input_image_tokens' => 0,
        'output_tokens' => 6450,
        'reasoning_tokens' => 0,
        'total_tokens' => 6450,
    ]);
    $ratesWhenCreated = TokenRateData::from([
        'input_text_tokens' => '5.00',
        'input_image_tokens' => '10.00',
        'output_tokens' => '80.00',
        'reasoning_tokens' => '12.50',
    ]);

    $cost = $this->calculator->providerCost($usage, $ratesWhenCreated);

    expect($cost->toDecimalString())->toBe('0.516000000');
});

it('adds the markup to the provider cost', function () {
    $price = $this->calculator->userPrice(Money::fromNanodollars(258_000_000));

    expect($price->out())->toBe(322_500_000);
});

it('rounds the marked-up price up to the next nanodollar', function (int $providerNanodollars, int $expectedNanodollars) {
    $price = $this->calculator->userPrice(Money::fromNanodollars($providerNanodollars));

    expect($price->out())->toBe($expectedNanodollars);
})->with([
    '1.25 rounds up to 2' => [1, 2],
    '3.75 rounds up to 4' => [3, 4],
    'exact stays exact' => [4, 5],
    'zero stays zero' => [0, 0],
]);

it('estimates the expected and maximum provider cost', function (
    int $promptLength,
    ImageSize $size,
    ImageQuality $quality,
    int $referenceImageCount,
    string $expected,
    string $max,
) {
    $estimate = $this->calculator->estimate(
        str_repeat('a', $promptLength),
        $size,
        $quality,
        $referenceImageCount,
        $this->pricing,
    );

    expect($estimate['expected']->toDecimalString())->toBe($expected)
        ->and($estimate['max']->toDecimalString())->toBe($max);
})->with([
    'docs worked maximum' => [400, ImageSize::Landscape, ImageQuality::High, 2, '0.330050000', '0.373875000'],
    'low quality, text variance rounds up' => [10, ImageSize::Square, ImageQuality::Low, 0, '0.014340000', '0.017470000'],
    'medium quality, one reference image' => [1, ImageSize::Portrait, ImageQuality::Medium, 1, '0.087405000', '0.098660000'],
]);

it('counts prompt characters rather than bytes', function () {
    $estimateFor = fn (string $prompt) => $this->calculator
        ->estimate($prompt, ImageSize::Square, ImageQuality::Low, 0, $this->pricing)['expected'];

    $accented = $estimateFor('ééééé');

    expect($accented->isEqualTo($estimateFor('aaaaa')))->toBeTrue()
        ->and($accented->isEqualTo($estimateFor(str_repeat('a', 10))))->toBeFalse();
});
