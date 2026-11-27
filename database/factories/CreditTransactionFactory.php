<?php

namespace Database\Factories;

use App\Enums\CreditTransactionType;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Amounts are signed by their effect on the user's credits: purchases and
 * releases add, holds and charges subtract.
 *
 * @extends Factory<CreditTransaction>
 */
class CreditTransactionFactory extends Factory
{
    /**
     * A $10 credit purchase.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'generation_id' => null,
            'type' => CreditTransactionType::Purchase,
            'amount' => Money::fromDecimalString('10.000000000'),
        ];
    }

    /**
     * The maximum cost held when the user submits a generation.
     */
    public function hold(?Generation $generation = null): static
    {
        return $this->forGeneration($generation, CreditTransactionType::Hold, '-0.086325000');
    }

    /**
     * The actual cost charged when the generation succeeds.
     */
    public function charge(?Generation $generation = null): static
    {
        return $this->forGeneration($generation, CreditTransactionType::Charge, '-0.072250000');
    }

    /**
     * The hold given back once the generation finishes.
     */
    public function release(?Generation $generation = null): static
    {
        return $this->forGeneration($generation, CreditTransactionType::Release, '0.086325000');
    }

    private function forGeneration(?Generation $generation, CreditTransactionType $type, string $amount): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => $generation->user_id ?? $attributes['user_id'],
            'generation_id' => $generation->id
                ?? fn (array $resolved) => Generation::factory()->create(['user_id' => $resolved['user_id']])->id,
            'type' => $type,
            'amount' => Money::fromDecimalString($amount),
        ]);
    }
}
