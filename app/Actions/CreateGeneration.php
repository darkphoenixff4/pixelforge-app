<?php

namespace App\Actions;

use App\Aggregates\CreditAccountAggregate;
use App\Aggregates\GenerationAggregate;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Exceptions\InsufficientCredits;
use App\Jobs\SubmitGenerationJob;
use App\Models\CreditAccount;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge\ApiClient;
use App\Services\Pixelforge\PricingCalculator;
use App\Support\Money;
use Illuminate\Support\Str;

class CreateGeneration
{
    public function __construct(
        private readonly ApiClient $apiClient,
        private readonly PricingCalculator $pricingCalculator,
    ) {}

    /**
     * @return array{expected_cost: Money, max_cost: Money, available_credit: Money, can_afford: bool}
     */
    public function userEstimate(
        User $user,
        string $prompt,
        ImageSize $size,
        ImageQuality $quality,
        int $referenceImageCount,
    ): array {
        $pricing = $this->apiClient->pricing();
        ['expected' => $expected, 'max' => $max] = $this->pricingCalculator->estimate(
            $prompt,
            $size,
            $quality,
            $referenceImageCount,
            $pricing
        );
        $expected = $this->pricingCalculator->userPrice($expected);
        $max = $this->pricingCalculator->userPrice($max);

        /** @var ?CreditAccount $creditAccount */
        $creditAccount = $user->creditAccount()->first();
        $availableCredit = $creditAccount->available ?? money(0);

        return [
            'expected_cost' => $expected,
            'max_cost' => $max,
            'available_credit' => $availableCredit,
            'can_afford' => ! $availableCredit->isLessThan($max),
        ];
    }

    /**
     * @param  list<string>  $referenceImages
     *
     * @throws InsufficientCredits
     */
    public function handle(
        User $user,
        string $prompt,
        ImageSize $size,
        ImageQuality $quality,
        array $referenceImages = []
    ): Generation {
        ['expected_cost' => $expected, 'max_cost' => $max, 'can_afford' => $canAfford] =
            $this->userEstimate(
                $user,
                $prompt,
                $size,
                $quality,
                count($referenceImages)
            );

        if (! $canAfford) {
            throw new InsufficientCredits('Cost is more than the current account balance');
        }
        $generationId = (string) Str::uuid7();
        GenerationAggregate::retrieve($generationId)
            ->request(
                userUuid: $user->uuid,
                prompt: $prompt,
                size: $size,
                quality: $quality,
                referenceImages: $referenceImages,
                expectedCost: $expected,
                maxCost: $max,
            )->persist();
        $generation = Generation::findOrFail($generationId);

        try {
            CreditAccountAggregate::retrieve($user->uuid)
                ->hold($generationId, $max)
                ->persist();
        } catch (InsufficientCredits $e) {
            GenerationAggregate::retrieve($generationId)
                ->submissionFailed('insufficient_credits', 'Cost is more than the current account balance')
                ->persist();
            throw $e;
        }

        dispatch(new SubmitGenerationJob($generation->id));

        return $generation;
    }
}
