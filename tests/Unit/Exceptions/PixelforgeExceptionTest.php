<?php

use App\Exceptions\PixelforgeException;

/*
 * What users see when Pixelforge refuses something. Pixelforge's own message only
 * reaches them when they can do something about it; anything that's our problem
 * (configuration, a broken response) gets a general message instead.
 */

function pixelforgeErrorFor(string $code): PixelforgeException
{
    return new PixelforgeException(
        type: 'api_error',
        apiCode: $code,
        status: 400,
        message: "Pixelforge said {$code}.",
    );
}

it('passes on Pixelforge’s message when the user can act on it', function (string $code) {
    expect(pixelforgeErrorFor($code)->getUserFacingMessage())->toBe("Pixelforge said {$code}.");
})->with(['content_policy_violation', 'validation_failed', 'daily_limit_exceeded']);

it('asks the user to try again later when Pixelforge is busy', function (string $code) {
    expect(pixelforgeErrorFor($code)->getUserFacingMessage())
        ->toBe('Pixelforge is busy right now. Please try again in a moment.');
})->with(['overloaded', 'rate_limit_exceeded', 'concurrency_limit_exceeded', 'unexpected_response']);

it('hides problems that are ours to fix', function (string $code) {
    expect(pixelforgeErrorFor($code)->getUserFacingMessage())
        ->toBe('Something has gone wrong. Please contact the site administrator.');
})->with(['invalid_api_key', 'idempotency_key_reused', 'not_found']);
