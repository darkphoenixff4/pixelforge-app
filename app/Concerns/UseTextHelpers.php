<?php

namespace App\Concerns;

use Illuminate\Support\Collection;

trait UseTextHelpers
{
    /**
     * @return Collection<int, array{value: string, title: string}>
     */
    public static function createDropdown(): Collection
    {
        return collect(self::cases())->map(fn (HasTextLabel $enum) => [
            'value' => $enum->value,
            'title' => $enum->label(),
        ]);
    }
}
