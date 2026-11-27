<?php

use App\Data\TokenUsageData;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

it('reads every token count from a usage payload', function () {
    $usage = TokenUsageData::from(pixelforgeFixture('generation-succeeded')['usage']);

    expect($usage->inputTextTokens)->toBe(12)
        ->and($usage->inputImageTokens)->toBe(765)
        ->and($usage->outputTokens)->toBe(6450)
        ->and($usage->reasoningTokens)->toBe(3184)
        ->and($usage->totalTokens)->toBe(10411);
});

it('rejects a usage payload with a missing token count', function () {
    $usage = pixelforgeFixture('generation-succeeded')['usage'];
    unset($usage['reasoning_tokens']);

    TokenUsageData::from($usage);
})->throws(ValidationException::class, 'reasoning tokens');

it('rejects a token count that is not a whole number', function () {
    $usage = [...pixelforgeFixture('generation-succeeded')['usage'], 'output_tokens' => 'lots'];

    TokenUsageData::from($usage);
})->throws(ValidationException::class, 'output tokens');
