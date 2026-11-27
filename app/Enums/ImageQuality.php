<?php

namespace App\Enums;

use App\Concerns\HasTextLabel;
use App\Concerns\UseTextHelpers;

enum ImageQuality: string implements HasTextLabel
{
    use UseTextHelpers;

    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Low',
            self::Medium => 'Medium',
            self::High => 'High',
        };
    }
}
