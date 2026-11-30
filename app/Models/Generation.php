<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Database\Factories\GenerationFactory;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property int $user_id
 * @property string|null $provider_id
 * @property string $prompt
 * @property ImageSize $size
 * @property ImageQuality $quality
 * @property GenerationStatus $status
 * @property list<string> $reference_images
 * @property Money $expected_cost
 * @property Money $max_cost
 * @property Money|null $provider_cost
 * @property Money|null $user_cost
 * @property array<string, mixed>|null $usage
 * @property array<string, string>|null $rates
 * @property string|null $image_url
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $image_url_expires_at
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $completed_at
 * @property string|null $error_code
 * @property string|null $error_message
 * @property int $submission_retries
 * @property string|null $submission_delay_code
 * @property-read Collection<int, CreditTransaction> $creditTransactions
 * @property-read int|null $credit_transactions_count
 * @property-read bool $image_expired
 * @property-read User $user
 *
 * @method static \Database\Factories\GenerationFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation whereCompletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation whereErrorCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation whereErrorMessage($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation whereExpectedCost($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation whereImageUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation whereImageUrlExpiresAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation whereMaxCost($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation wherePrompt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation whereProviderCost($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation whereProviderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation whereQuality($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation whereRates($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation whereReferenceImages($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation whereSize($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation whereStartedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation whereSubmittedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation whereUsage($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation whereUserCost($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Generation whereUserId($value)
 *
 * @mixin \Eloquent
 */
#[Unguarded]
class Generation extends Model
{
    /** @use HasFactory<GenerationFactory> */
    use HasFactory, HasUuids;

    protected function casts(): array
    {
        return [
            'status' => GenerationStatus::class,
            'size' => ImageSize::class,
            'quality' => ImageQuality::class,
            'reference_images' => 'array',
            'usage' => 'array',
            'rates' => 'array',
            'expected_cost' => MoneyCast::class,
            'max_cost' => MoneyCast::class,
            'provider_cost' => MoneyCast::class,
            'user_cost' => MoneyCast::class,
            'image_url_expires_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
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
     * @return HasMany<CreditTransaction, $this>
     */
    public function creditTransactions(): HasMany
    {
        return $this->hasMany(CreditTransaction::class);
    }

    /**
     * @return Attribute<bool, bool>
     */
    public function imageExpired(): Attribute
    {
        return Attribute::get(fn (): bool => ! ($this->image_url_expires_at === null) && now()->isAfter($this->image_url_expires_at));
    }
}
