<?php

namespace App\Models;

use App\Enums\WebhookType;
use Carbon\CarbonImmutable;
use Database\Factories\WebhookDeliveryFactory;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property WebhookType $type
 * @property string|null $provider_generation_id
 * @property int $attempt
 * @property int $times_received
 * @property array<array-key, mixed> $payload
 * @property CarbonImmutable $received_at
 * @property CarbonImmutable|null $processed_at
 * @property CarbonImmutable|null $failed_at
 * @property string|null $error
 *
 * @method static \Database\Factories\WebhookDeliveryFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WebhookDelivery newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WebhookDelivery newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WebhookDelivery query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WebhookDelivery whereAttempt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WebhookDelivery whereError($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WebhookDelivery whereFailedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WebhookDelivery whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WebhookDelivery wherePayload($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WebhookDelivery whereProcessedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WebhookDelivery whereProviderGenerationId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WebhookDelivery whereReceivedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WebhookDelivery whereTimesReceived($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WebhookDelivery whereType($value)
 *
 * @mixin \Eloquent
 */
#[Table(keyType: 'string', incrementing: false, timestamps: false)]
#[Unguarded]
class WebhookDelivery extends Model
{
    /** @use HasFactory<WebhookDeliveryFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => WebhookType::class,
            'payload' => 'array',
            'received_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
        ];
    }
}
