<?php

declare(strict_types=1);

namespace App\Enum;

enum ForecastSource: string
{
    case API = 'api';
    case GENERATED = 'generated';
    case MANUAL = 'manual';
}
