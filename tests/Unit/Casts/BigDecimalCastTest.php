<?php

use App\Casts\BigDecimalCast;
use App\Data\TokenData;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Tests\TestCase;

uses(TestCase::class);

function tokensPayloadWithVariance(mixed $variance): array
{
    $tokens = json_decode(
        file_get_contents(__DIR__.'/../../Fixtures/pixelforge/pricing.json'),
        associative: true,
    )['tokens'];

    return [...$tokens, 'text_token_variance' => $variance];
}

function modelWithBigDecimalCast(): Model
{
    return new class extends Model
    {
        protected function casts(): array
        {
            return ['amount' => BigDecimalCast::class];
        }
    };
}

it('keeps the fractional part of a JSON float when creating data', function () {
    $tokens = TokenData::from(tokensPayloadWithVariance(0.15));

    expect($tokens->textTokenVariance->isEqualTo('0.15'))->toBeTrue();
});

it('casts every input type to the exact value when creating data', function (mixed $input, string $expected) {
    $tokens = TokenData::from(tokensPayloadWithVariance($input));

    expect($tokens->textTokenVariance->isEqualTo($expected))->toBeTrue();
})->with([
    'float' => [0.15, '0.15'],
    'string' => ['0.15', '0.15'],
    'integer' => [2, '2'],
    'BigDecimal instance' => [BigDecimal::of('0.15'), '0.15'],
]);

it('outputs the exact value as a string when transforming data', function () {
    $tokens = TokenData::from(tokensPayloadWithVariance(0.15));

    expect($tokens->toArray()['textTokenVariance'])->toBe('0.15');
});

it('reads database values without losing precision', function (mixed $stored, string $expected) {
    $model = modelWithBigDecimalCast()->setRawAttributes(['amount' => $stored]);

    expect($model->amount)->toBeInstanceOf(BigDecimal::class)
        ->and($model->amount->isEqualTo($expected))->toBeTrue();
})->with([
    'decimal string' => ['0.150000000', '0.15'],
    'float' => [0.15, '0.15'],
    'integer' => [7, '7'],
]);

it('reads a null database value as null', function () {
    $model = modelWithBigDecimalCast()->setRawAttributes(['amount' => null]);

    expect($model->amount)->toBeNull();
});

it('stores the exact value as a string', function () {
    $model = modelWithBigDecimalCast();

    $model->amount = BigDecimal::of('0.15');

    expect($model->getAttributes()['amount'])->toBe('0.15');
});

it('stores null as null', function () {
    $model = modelWithBigDecimalCast();

    $model->amount = null;

    expect($model->getAttributes()['amount'])->toBeNull();
});
