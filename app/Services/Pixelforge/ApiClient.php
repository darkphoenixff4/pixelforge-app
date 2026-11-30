<?php

namespace App\Services\Pixelforge;

use App\Data\GenerationData;
use App\Data\PricingData;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Exceptions\PixelforgeException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class ApiClient
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        protected readonly string $url,
        protected readonly string $apiKey
    ) {}

    private function request(): PendingRequest
    {
        return Http::baseUrl($this->url)
            ->withToken($this->apiKey)
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(15);
    }

    /**
     * @param  list<string>  $referenceImages
     *
     * @throws PixelforgeException|ConnectionException
     */
    public function createGeneration(
        string $prompt,
        ImageSize $size,
        ImageQuality $quality,
        array $referenceImages,
        string $generationId
    ): GenerationData {
        $response = $this
            ->request()
            ->withHeaders([
                'Idempotency-Key' => $generationId,
            ])
            ->post('/generations', [
                'prompt' => $prompt,
                'size' => $size->value,
                'quality' => $quality->value,
                'reference_images' => $referenceImages,
                'metadata' => [
                    'generation_id' => $generationId,
                ],
            ]);
        $this->throwIfFailed($response);

        return GenerationData::from($response->json());
    }

    public function getGeneration(string $providerId): GenerationData
    {
        $response = $this
            ->request()
            ->get('/generations/'.$providerId);
        $this->throwIfFailed($response);

        return GenerationData::from($response->json());
    }

    public function pricing(): PricingData
    {
        $json = Cache::remember('pixelforge.pricing', 300, function (): array {
            $response = $this
                ->request()
                ->get('/pricing');
            $this->throwIfFailed($response);

            return $response->json();
        });

        return PricingData::from($json);
    }

    public function usage(CarbonImmutable $start, CarbonImmutable $end): mixed
    {
        $response = $this
            ->request()
            ->get('/usage', [
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
            ]);
        $this->throwIfFailed($response);

        return $response->json();
    }

    /**
     * @throws PixelforgeException
     */
    private function throwIfFailed(
        Response $response
    ): void {
        if ($response->failed()) {
            if ($response->json() === null) {
                throw new PixelforgeException(
                    'invalid_response_error',
                    'unexpected_response',
                    $response->status(),
                    'Something went wrong with the Pixelforge response'
                );
            }
            throw PixelforgeException::fromApiResponse(
                $response->json('error'),
                $response->status(),
                $response->hasHeader('Retry-After') ? (int) $response->header('Retry-After') : null
            );
        }

    }
}
