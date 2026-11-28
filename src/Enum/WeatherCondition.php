<?php

declare(strict_types=1);

namespace App\Enum;

enum WeatherCondition: string
{
    case CLEAR = 'clear';
    case CLOUDS = 'clouds';
    case RAIN = 'rain';
    case SNOW = 'snow';
    case STORM = 'storm';
    case FOG = 'fog';
    case WIND = 'wind';
}
