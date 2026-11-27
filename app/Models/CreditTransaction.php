<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\CreditTransactionType;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Database\Factories\CreditTransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property int $user_id
 * @property string|null $generation_id
 * @property CreditTransactionType $type
 * @property Money $amount
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Generation|null $generation
 * @property-read User $user
 *
 * @method static \Database\Factories\CreditTransactionFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CreditTransaction newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CreditTransaction newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CreditTransaction query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CreditTransaction whereAmount($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CreditTransaction whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CreditTransaction whereGenerationId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CreditTransaction whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CreditTransaction whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CreditTransaction whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CreditTransaction whereUserId($value)
 *
 * @mixin \Eloquent
 */
#[Unguarded]
class CreditTransaction extends Model
{
    /** @use HasFactory<CreditTransactionFactory> */
    use HasFactory, HasUuids;

    protected function casts(): array
    {
        return [
            'amount' => MoneyCast::class,
            'type' => CreditTransactionType::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Generation, $this>
     */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }
}
