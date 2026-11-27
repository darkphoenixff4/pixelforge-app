<?php

namespace App\Services\Pixelforge;

use App\Data\PricingData;
use App\Data\TokenRateData;
use App\Data\TokenUsageData;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

readonly class PricingCalculator
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        protected int $markupPercent
    ) {
        //
    }

    public function providerCost(TokenUsageData $usage, TokenRateData $rates): Money
    {
        return $rates
            ->inputTextTokens
            ->multipliedBy($usage->inputTextTokens)
            ->plus(
                $rates
                    ->inputImageTokens
                    ->multipliedBy($usage->inputImageTokens)
            )
            ->plus(
                $rates
                    ->outputTokens
                    ->multipliedBy($usage->outputTokens)
            )
            ->plus(
                $rates
                    ->reasoningTokens
                    ->multipliedBy($usage->reasoningTokens)
            )
            ->dividedBy(1000000);
    }

    public function userPrice(Money $total): Money
    {
        return $total
            ->multipliedBy(
                BigDecimal::of("{$this->markupPercent}/100")->plus('1'),
                RoundingMode::Ceiling
            );
    }

    /**
     * @return array{expected: Money, max: Money}
     */
    public function estimate(
        string $prompt,
        ImageSize $size,
        ImageQuality $quality,
        int $referenceImageCount,
        PricingData $pricingData,
    ): array {
        $expected = money('0');
        $max = money('0');

        // Input text token cost
        $promptLength = str($prompt)->length();
        $inputTextTokenCount = BigDecimal::of($promptLength)
            ->dividedBy(
                $pricingData->tokens->charactersPerTextToken,
                0,
                RoundingMode::Ceiling
            );
        $inputTextTokenCountMax = $inputTextTokenCount
            ->multipliedBy(BigDecimal::of($pricingData->tokens->textTokenVariance)->plus('1'))
            ->toScale(0, RoundingMode::Ceiling);

        $expected = $expected->plus($pricingData->rates->inputTextTokens->multipliedBy($inputTextTokenCount));
        $max = $max->plus($pricingData->rates->inputTextTokens->multipliedBy($inputTextTokenCountMax));

        // Input image token cost
        $inputImageTokenCount = BigDecimal::of($referenceImageCount)->multipliedBy(
            $pricingData->tokens->perReferenceImage
        );
        $expected = $expected->plus($pricingData->rates->inputImageTokens->multipliedBy($inputImageTokenCount));
        $max = $max->plus($pricingData->rates->inputImageTokens->multipliedBy($inputImageTokenCount));

        // Output token cost
        $outputTokenCount = $pricingData->tokens->output->get($quality)->get($size);
        $expected = $expected->plus($pricingData->rates->outputTokens->multipliedBy($outputTokenCount));
        $max = $max->plus($pricingData->rates->outputTokens->multipliedBy($outputTokenCount));

        // Reasoning token cost
        $range = $pricingData->tokens->reasoning->get($quality);
        $average = $range->min->plus($range->max)->dividedBy(2, 0, RoundingMode::Floor);
        $expected = $expected->plus($pricingData->rates->reasoningTokens->multipliedBy($average));
        $max = $max->plus($pricingData->rates->reasoningTokens->multipliedBy($range->max));

        return [
            'expected' => $expected
                ->dividedBy(1000000),
            'max' => $max
                ->dividedBy(1000000),
        ];
    }
}
