<?php

use App\Casts\MoneyCast;
use App\Data\TokenRateData;
use App\Support\Money;
use Brick\Math\Exception\NumberFormatException;
use Brick\Math\Exception\RoundingNecessaryException;
use Illuminate\Database\Eloquent\Model;
use Tests\TestCase;

uses(TestCase::class);

function ratesPayload(mixed $outputRate): array
{
    return [
        'input_text_tokens' => '5.00',
        'input_image_tokens' => '10.00',
        'output_tokens' => $outputRate,
        'reasoning_tokens' => '12.50',
    ];
}

function modelWithMoneyCast(): Model
{
    return new class extends Model
    {
        protected function casts(): array
        {
            return ['amount' => MoneyCast::class];
        }
    };
}

it('casts every input type to the exact amount when creating data', function (mixed $input, int $expectedNanodollars) {
    $rates = TokenRateData::from(ratesPayload($input));

    expect($rates->outputTokens->out())->toBe($expectedNanodollars);
})->with([
    'pixelforge decimal string' => ['40.00', 40_000_000_000],
    'sub-cent decimal string' => ['0.000000001', 1],
    'float' => [12.5, 12_500_000_000],
    'Money instance' => [Money::fromNanodollars(123), 123],
]);

it('rejects input it cannot represent instead of storing zero', function (mixed $input, string $exception) {
    expect(fn () => TokenRateData::from(ratesPayload($input)))->toThrow($exception);
})->with([
    'not a number' => ['abc', NumberFormatException::class],
    'smaller than a nanodollar' => ['0.0000000001', RoundingNecessaryException::class],
]);

it('outputs the exact amount as a nine-decimal string when transforming data', function () {
    $rates = TokenRateData::from(ratesPayload('12.5'));

    expect($rates->toArray()['output_tokens'])->toBe('12.500000000');
});

it('reads database values without losing precision', function () {
    $model = modelWithMoneyCast()->setRawAttributes(['amount' => '0.305510000']);

    expect($model->amount)->toBeInstanceOf(Money::class)
        ->and($model->amount->out())->toBe(305_510_000);
});

it('reads a null database value as null', function () {
    $model = modelWithMoneyCast()->setRawAttributes(['amount' => null]);

    expect($model->amount)->toBeNull();
});

it('stores the exact amount as a nine-decimal string', function () {
    $model = modelWithMoneyCast();

    $model->amount = Money::fromNanodollars(305_510_000);

    expect($model->getAttributes()['amount'])->toBe('0.305510000');
});

it('stores null as null', function () {
    $model = modelWithMoneyCast();

    $model->amount = null;

    expect($model->getAttributes()['amount'])->toBeNull();
});
