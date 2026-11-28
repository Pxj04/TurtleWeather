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

    public function emoji(): string
    {
        return match ($this) {
            self::CLEAR => '☀️',
            self::CLOUDS => '☁️',
            self::RAIN => '🌧️',
            self::SNOW => '🌨️',
            self::STORM => '⛈️',
            self::FOG => '🌫️',
            self::WIND => '💨',
        };
    }

    /** Klucz tłumaczenia (opisy pogody tłumaczymy sami — SRS 7). */
    public function translationKey(): string
    {
        return 'weather.condition.'.$this->value;
    }
}
