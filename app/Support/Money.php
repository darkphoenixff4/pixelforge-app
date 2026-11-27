<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use NoDiscard;

class Money
{
    const NANO = 1000000000;

    /**
     * Create a new class instance.
     */
    public function __construct(
        public readonly BigDecimal $value
    ) {
        //
    }

    public static function fromDecimalString(string $value): self
    {
        return new self(BigDecimal::of($value)->multipliedBy(self::NANO)->toScale(0));
    }

    public static function fromNanodollars(int $nanodollars): self
    {
        return new self(BigDecimal::of($nanodollars)->toScale(0));
    }

    #[NoDiscard]
    public function plus(Money $value): self
    {
        return new self($this->value->plus($value->value));
    }

    #[NoDiscard]
    public function minus(Money $value): self
    {
        return new self($this->value->minus($value->value));
    }

    #[NoDiscard]
    public function multipliedBy(int|string|BigDecimal $factor, RoundingMode $mode = RoundingMode::Unnecessary): self
    {
        return new self($this->value->multipliedBy($factor)->toScale(0, $mode));
    }

    #[NoDiscard]
    public function dividedBy(int $factor, RoundingMode $mode = RoundingMode::Unnecessary): self
    {
        return new self($this->value->dividedBy($factor, 0, $mode));
    }

    public function out(): int
    {
        return $this->value->toInt();
    }

    public function toDecimalString(): string
    {
        return $this->value->dividedByExact(self::NANO)->toScale(9)->toString();
    }

    public function isEqualTo(Money $value): bool
    {
        return $this->value->isEqualTo($value->value);
    }

    public function isGreaterThan(Money $value): bool
    {
        return $this->value->isGreaterThan($value->value);
    }

    public function isLessThan(Money $value): bool
    {
        return $this->value->isLessThan($value->value);
    }

    public function isZero(): bool
    {
        return $this->value->isZero();
    }

    public function isNegative(): bool
    {
        return $this->value->isNegative();
    }

    public function isNegativeOrZero(): bool
    {
        return $this->value->isNegativeOrZero();
    }
}
