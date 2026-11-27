<?php

namespace Database\Factories;

use App\Models\CreditAccount;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CreditAccount>
 */
class CreditAccountFactory extends Factory
{
    /**
     * An empty account.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'balance' => Money::fromNanodollars(0),
            'held' => Money::fromNanodollars(0),
        ];
    }

    /**
     * An account holding the given balance, in dollars.
     */
    public function withBalance(string $dollars): static
    {
        return $this->state(fn (array $attributes) => [
            'balance' => Money::fromDecimalString($dollars),
        ]);
    }
}
