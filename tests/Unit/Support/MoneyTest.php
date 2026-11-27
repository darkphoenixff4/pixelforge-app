<?php

use App\Enums\MoneyType;
use App\Support\Money;
use Brick\Math\Exception\NumberFormatException;
use Brick\Math\Exception\RoundingNecessaryException;
use Brick\Math\RoundingMode;

it('converts string to nanodollars', function () {
    expect(Money::fromDecimalString('0.046125000')->out())->toBe(46125000);
});

it('converts string to nanodollars using helper function', function () {
    expect(money('0.046125000')->out())->toBe(46125000);
});

it('converts dollar total to nanodollars', function () {
    expect(Money::fromDecimalString('12.50')->out())->toBe(12500000000);
});

it('converts dollar total to nanodollars using helper function', function () {
    expect(money('12.50')->out())->toBe(12500000000);
});

it('accepts nanodollars', function () {
    expect(Money::fromNanodollars(12500000000)->out())->toBe(12500000000);
});

it('accepts nanodollars using helper function', function () {
    expect(money(12500000000, MoneyType::Nanodollars)->out())->toBe(12500000000);
});

it('rejects amounts smaller than a nanodollar', function () {
    Money::fromDecimalString('0.0000000001');
})->throws(RoundingNecessaryException::class);

it('rejects strings that are not numbers', function () {
    Money::fromDecimalString('abc');
})->throws(NumberFormatException::class);

it('adds two amounts', function () {
    $sum = Money::fromNanodollars(300)->plus(Money::fromNanodollars(200));

    expect($sum->out())->toBe(500);
});

it('subtracts two amounts and can go negative', function () {
    $difference = Money::fromNanodollars(200)->minus(Money::fromNanodollars(300));

    expect($difference->out())->toBe(-100);
});

it('returns a new instance instead of changing the original', function () {
    $original = Money::fromNanodollars(100);

    (void) $original->plus(Money::fromNanodollars(50));

    expect($original->out())->toBe(100);
});

it('multiplies by an integer', function () {
    expect(Money::fromNanodollars(12_500)->multipliedBy(3184)->out())->toBe(39_800_000);
});

it('divides exactly when no rounding is needed', function () {
    expect(Money::fromNanodollars(12)->dividedBy(4)->out())->toBe(3);
});

it('refuses to divide when the result would need rounding', function () {
    (void) Money::fromNanodollars(10)->dividedBy(4);
})->throws(RoundingNecessaryException::class);

it('rounds division using the given mode', function (RoundingMode $mode, int $expected) {
    expect(Money::fromNanodollars(10)->dividedBy(4, $mode)->out())->toBe($expected);
})->with([
    'ceiling rounds up' => [RoundingMode::Ceiling, 3],
    'floor rounds down' => [RoundingMode::Floor, 2],
]);

it('formats as a nine-decimal dollar string', function (int $nanodollars, string $expected) {
    expect(Money::fromNanodollars($nanodollars)->toDecimalString())->toBe($expected);
})->with([
    'zero' => [0, '0.000000000'],
    'one nanodollar' => [1, '0.000000001'],
    'docs usage example' => [169_080_000, '0.169080000'],
    'whole dollars' => [12_500_000_000, '12.500000000'],
    'negative' => [-1_500_000_000, '-1.500000000'],
]);

it('round-trips a Pixelforge cost string unchanged', function () {
    expect(Money::fromDecimalString('0.373875000')->toDecimalString())->toBe('0.373875000');
});

it('compares equal amounts regardless of how they were created', function () {
    expect(Money::fromDecimalString('12.5')->isEqualTo(Money::fromNanodollars(12_500_000_000)))->toBeTrue()
        ->and(Money::fromNanodollars(1)->isEqualTo(Money::fromNanodollars(2)))->toBeFalse();
});

it('compares greater and less than', function () {
    $small = Money::fromNanodollars(1);
    $large = Money::fromNanodollars(2);

    expect($large->isGreaterThan($small))->toBeTrue()
        ->and($small->isGreaterThan($large))->toBeFalse()
        ->and($small->isLessThan($large))->toBeTrue()
        ->and($small->isGreaterThan($small))->toBeFalse();
});

it('reports zero and negative amounts', function (int $nanodollars, bool $zero, bool $negative, bool $negativeOrZero) {
    $money = Money::fromNanodollars($nanodollars);

    expect($money->isZero())->toBe($zero)
        ->and($money->isNegative())->toBe($negative)
        ->and($money->isNegativeOrZero())->toBe($negativeOrZero);
})->with([
    'positive' => [5, false, false, false],
    'zero' => [0, true, false, true],
    'negative' => [-5, false, true, true],
]);
