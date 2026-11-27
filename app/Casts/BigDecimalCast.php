<?php

namespace App\Casts;

use Brick\Math\BigDecimal;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Spatie\LaravelData\Casts\Cast;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Support\Creation\CreationContext;
use Spatie\LaravelData\Support\DataProperty;
use Spatie\LaravelData\Support\Transformation\TransformationContext;
use Spatie\LaravelData\Transformers\Transformer;

/**
 * @implements CastsAttributes<BigDecimal|null, BigDecimal|null>
 */
class BigDecimalCast implements Cast, CastsAttributes, Transformer
{
    /**
     * Cast the given value.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?BigDecimal
    {
        return $value === null ? null : BigDecimal::of((string) $value);
    }

    /**
     * Prepare the given value for storage.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value?->toString();
    }

    /**
     * @param  array<string, mixed>  $properties
     * @param  CreationContext<Data>  $context
     */
    public function cast(DataProperty $property, mixed $value, array $properties, CreationContext $context): ?BigDecimal
    {
        if ($value instanceof BigDecimal) {
            return $value;
        }

        return $value === null ? null : BigDecimal::of((string) $value);
    }

    public function transform(DataProperty $property, mixed $value, TransformationContext $context): ?string
    {
        return match (true) {
            $value === null => null,
            $value instanceof BigDecimal => $value->toString(),
            default => throw new InvalidArgumentException("{$property->name} must be a BigDecimal instance."),
        };
    }
}
