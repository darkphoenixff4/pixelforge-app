<?php

namespace Database\Factories;

use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Models\Generation;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Costs are consistent with Pixelforge's published rates for a medium 1024x1024
 * image: the succeeded state's provider cost is exactly what its usage and rates
 * bill to, and the user cost is that plus the 25% markup.
 *
 * @extends Factory<Generation>
 */
class GenerationFactory extends Factory
{
    /**
     * A generation the user has requested that Pixelforge has not accepted yet.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'provider_id' => null,
            'prompt' => fake()->sentence(),
            'size' => ImageSize::Square,
            'quality' => ImageQuality::Medium,
            'status' => GenerationStatus::Queued,
            'reference_images' => [],
            'expected_cost' => Money::fromDecimalString('0.072250000'),
            'max_cost' => Money::fromDecimalString('0.086325000'),
            'provider_cost' => null,
            'user_cost' => null,
            'usage' => null,
            'rates' => null,
            'image_url' => null,
            'image_url_expires_at' => null,
            'submitted_at' => null,
            'started_at' => null,
            'completed_at' => null,
            'error_code' => null,
            'error_message' => null,
        ];
    }

    /**
     * Pixelforge accepted the generation and fixed its rates.
     */
    public function submitted(): static
    {
        return $this->state(fn (array $attributes) => [
            'provider_id' => 'gen_'.Str::ulid(),
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => '40.00',
                'reasoning_tokens' => '12.50',
            ],
            'submitted_at' => now(),
        ]);
    }

    /**
     * The generation left Pixelforge's queue.
     */
    public function processing(): static
    {
        return $this->submitted()->state(fn (array $attributes) => [
            'status' => GenerationStatus::Processing,
            'started_at' => now(),
        ]);
    }

    /**
     * The generation finished, with usage that bills to exactly its provider cost.
     */
    public function succeeded(): static
    {
        return $this->processing()->state(fn (array $attributes) => [
            'status' => GenerationStatus::Succeeded,
            'usage' => [
                'input_text_tokens' => 10,
                'input_image_tokens' => 0,
                'output_tokens' => 1100,
                'reasoning_tokens' => 1100,
                'total_tokens' => 2210,
            ],
            'provider_cost' => Money::fromDecimalString('0.057800000'),
            'user_cost' => Money::fromDecimalString('0.072250000'),
            'image_url' => 'https://pixelforge.promptedit.dev/images/'.Str::random(26).'.png?expires=1762351409&signature=test',
            'image_url_expires_at' => now()->addDay(),
            'completed_at' => now(),
        ]);
    }

    /**
     * The generation failed after Pixelforge accepted it, so nothing is billed.
     */
    public function failed(): static
    {
        return $this->processing()->state(fn (array $attributes) => [
            'status' => GenerationStatus::Failed,
            'error_code' => 'generation_failed',
            'error_message' => 'The model could not produce an image for this prompt.',
            'completed_at' => now(),
        ]);
    }
}
