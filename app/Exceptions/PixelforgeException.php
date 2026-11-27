<?php

namespace App\Exceptions;

use Exception;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

class PixelforgeException extends Exception
{
    /**
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(
        public readonly string $type,
        public readonly string $apiCode,
        public readonly int $status,
        string $message,
        public readonly ?string $param = null,
        public readonly array $errors = [],
        public readonly ?int $retryAfter = null
    ) {
        parent::__construct($message);
    }

    private static function setupResolver(OptionsResolver $resolver): OptionsResolver
    {
        return $resolver
            ->setRequired(['type', 'code', 'status', 'message'])
            ->setDefaults([
                'param' => null,
                'errors' => [],
                'retryAfter' => null,
            ])
            ->setAllowedTypes('type', ['string'])
            ->setAllowedTypes('code', ['string'])
            ->setAllowedTypes('status', ['int', 'string'])
            ->setAllowedTypes('message', ['string'])
            ->setAllowedTypes('param', ['null', 'string'])
            ->setAllowedTypes('errors', ['null', 'array'])
            ->setAllowedTypes('retryAfter', ['null', 'int'])
            ->setNormalizer('status', fn (Options $options, string|int $value): int => (int) $value);
    }

    /**
     * @param array{
     *     type: string,
     *     code: string,
     *     message: string,
     *     param: ?string,
     *     errors: ?array<string, list<string>>
     * } $response
     */
    public static function fromApiResponse(array $response, string|int $status, ?int $retryAfter): self
    {
        $resolver = self::setupResolver(new OptionsResolver);
        $newResponse = $resolver->resolve([
            ...$response,
            'status' => $status,
            'retryAfter' => $retryAfter,
        ]);
        $newResponse['apiCode'] = $newResponse['code'];
        unset($newResponse['code']);

        return new self(
            ...$newResponse
        );
    }

    public function isRetryable(): bool
    {
        return collect(['rate_limit_exceeded', 'concurrency_limit_exceeded', 'overloaded', 'unexpected_response'])
            ->contains($this->apiCode);
    }

    public function getUserFacingMessage(): string
    {
        if ($this->isRetryable()) {
            return 'Pixelforge is busy right now. Please try again in a moment.';
        }

        return match ($this->apiCode) {
            'content_policy_violation', 'validation_failed', 'daily_limit_exceeded' => $this->getMessage(),
            default => 'Something has gone wrong. Please contact the site administrator.',
        };
    }
}
