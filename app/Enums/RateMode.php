<?php

declare(strict_types=1);

namespace App\Enums;

enum RateMode: string
{
    case Auto = 'auto';
    case LastKnown = 'last_known';
    case Manual = 'manual';
}
