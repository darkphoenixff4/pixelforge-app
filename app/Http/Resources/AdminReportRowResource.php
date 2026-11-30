<?php

namespace App\Http\Resources;

use App\Models\Generation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One user's succeeded generations on one day (UTC, by completed_at).
 *
 * @mixin Generation
 *
 * @property string $day
 * @property int|string $generations
 * @property string $charged
 * @property string $provider_total
 * @property string $profit
 */
class AdminReportRowResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'day' => $this->day,
            'user' => [
                'id' => $this->user_id,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ],
            'generations' => (int) $this->generations,
            'charged' => $this->charged,
            'provider_total' => $this->provider_total,
            'profit' => $this->profit,
        ];
    }
}
