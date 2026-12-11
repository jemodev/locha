<?php

declare(strict_types=1);

namespace App\Enums;

enum RateSource: string
{
    case Bcv = 'bcv';
    case Fallback = 'fallback';
    case Manual = 'manual';

    public function isCacheable(): bool
    {
        return match ($this) {
            self::Bcv, self::Fallback => true,
            self::Manual => false,
        };
    }
}
