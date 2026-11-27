<?php

use App\Support\Money;

if (! function_exists('money')) {
    function money(string|int $value): Money
    {
        return match (true) {
            is_int($value) => Money::fromNanodollars($value),
            default => Money::fromDecimalString($value)
        };
    }
}
