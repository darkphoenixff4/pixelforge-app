<?php

namespace App\Http\Resources;

use App\Models\CreditAccount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CreditAccount
 */
class CreditAccountResource extends JsonResource
{
    public static $wrap = null;

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'balance' => $this->balance->toDecimalString(),
            'held' => $this->held->toDecimalString(),
            'available' => $this->available->toDecimalString(),
        ];
    }
}
