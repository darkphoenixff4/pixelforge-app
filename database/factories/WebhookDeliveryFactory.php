<?php

namespace Database\Factories;

use App\Enums\WebhookType;
use App\Models\WebhookDelivery;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<WebhookDelivery>
 */
class WebhookDeliveryFactory extends Factory
{
    /**
     * A generation.succeeded delivery that has been received but not processed yet.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $eventId = 'evt_'.Str::ulid();
        $providerGenerationId = 'gen_'.Str::ulid();

        return [
            'id' => $eventId,
            'type' => WebhookType::Succeeded,
            'provider_generation_id' => $providerGenerationId,
            'attempt' => 1,
            'times_received' => 1,
            'payload' => [
                'id' => $eventId,
                'object' => 'event',
                'type' => WebhookType::Succeeded->value,
                'created_at' => now()->toIso8601ZuluString(),
                'data' => ['object' => ['id' => $providerGenerationId, 'object' => 'generation', 'status' => 'succeeded']],
            ],
            'received_at' => now(),
            'processed_at' => null,
            'failed_at' => null,
            'error' => null,
        ];
    }

    public function processed(): static
    {
        return $this->state(fn (array $attributes) => [
            'processed_at' => now(),
        ]);
    }

    public function failed(string $error = 'No generation matches this event.'): static
    {
        return $this->state(fn (array $attributes) => [
            'failed_at' => now(),
            'error' => $error,
        ]);
    }
}
