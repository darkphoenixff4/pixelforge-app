<?php

namespace App\Http\Requests;

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GenerationStoreRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'prompt' => 'required|string|max:4000',
            'size' => [
                'required',
                Rule::enum(ImageSize::class),
            ],
            'quality' => [
                'required',
                Rule::enum(ImageQuality::class),
            ],
            'reference_images' => 'array|max:4',
            'reference_images.*' => 'string|url:http,https',
        ];
    }
}
