<?php

namespace App\Http\Resources;

use App\Models\Generation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Generation
 */
class GenerationResource extends JsonResource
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
            'id' => $this->id,
            'prompt' => $this->prompt,
            'size' => $this->size,
            'quality' => $this->quality,
            'status' => $this->status,
            'reference_images' => $this->reference_images,
            'expected_cost' => $this->expected_cost->toDecimalString(),
            'max_cost' => $this->max_cost->toDecimalString(),
            'user_cost' => $this->user_cost?->toDecimalString(),
            'usage' => $this->usage,
            'image_url' => $this->image_expired ? null : $this->image_url,
            'created_at' => $this->created_at,
            'image_expired' => $this->image_expired,
            'started_at' => $this->started_at,
            'completed_at' => $this->completed_at,
            'error_message' => $this->error_message,
            'submission_retries' => $this->submission_retries,
            'submission_delay_code' => $this->submission_delay_code,
        ];
    }
}
