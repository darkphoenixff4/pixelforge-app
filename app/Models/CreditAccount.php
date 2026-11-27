<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Support\Money;
use Database\Factories\CreditAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $user_id
 * @property Money $balance
 * @property Money $held
 * @property-read Money $available
 * @property-read User $user
 *
 * @method static \Database\Factories\CreditAccountFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CreditAccount newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CreditAccount newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CreditAccount query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CreditAccount whereBalance($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CreditAccount whereHeld($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CreditAccount whereUserId($value)
 *
 * @mixin \Eloquent
 */
#[Table(key: 'user_id', incrementing: false, timestamps: false)]
#[Unguarded]
class CreditAccount extends Model
{
    /** @use HasFactory<CreditAccountFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'balance' => MoneyCast::class,
            'held' => MoneyCast::class,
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
     * @return Attribute<Money, Money>
     */
    public function available(): Attribute
    {
        return Attribute::get(fn (): Money => $this->balance->minus($this->held));
    }
}
