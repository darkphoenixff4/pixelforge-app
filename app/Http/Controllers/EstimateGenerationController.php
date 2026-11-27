<?php

namespace App\Http\Controllers;

use App\Actions\CreateGeneration;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Exceptions\PixelforgeException;
use App\Http\Requests\GenerationStoreRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;

class EstimateGenerationController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(GenerationStoreRequest $request, CreateGeneration $createGeneration): JsonResponse
    {
        $user = $request->user();
        $prompt = $request->validated('prompt');
        $size = $request->enum('size', ImageSize::class);
        $quality = $request->enum('quality', ImageQuality::class);
        $referenceImages = $request->validated('reference_images') ?? [];

        try {
            $estimate = $createGeneration->userEstimate(
                $user,
                $prompt,
                $size,
                $quality,
                count($referenceImages)
            );
        } catch (PixelforgeException $e) {
            report($e);

            return response()->json(['message' => $e->getUserFacingMessage()], 503);
        } catch (ConnectionException $e) {
            report($e);

            return response()->json(['message' => 'Unable to connect to Pixelforge momentarily.'], 503);
        }

        return response()->json([
            'expected_cost' => $estimate['expected_cost']->toDecimalString(),
            'max_cost' => $estimate['max_cost']->toDecimalString(),
            'available_credit' => $estimate['available_credit']->toDecimalString(),
            'can_afford' => $estimate['can_afford'],
        ]);
    }
}
