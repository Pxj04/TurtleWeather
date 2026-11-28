<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\WeatherCondition;

/**
 * Krótka porada żółwia pod jego obrazkiem (WF-17), np. „Weź parasol”.
 * Zwraca klucz tłumaczenia (tip.*) — najważniejsza sprawa wygrywa (burza > opady > mróz > upał > wiatr…).
 */
final class TurtleTips
{
    public static function for(WeatherCondition $condition, float $temperature, float $windKmh, float $precipitation, bool $night): string
    {
        return match (true) {
            $condition === WeatherCondition::STORM => 'tip.storm',
            $condition === WeatherCondition::SNOW => 'tip.snow',
            $condition === WeatherCondition::RAIN || $precipitation >= 0.3 => $precipitation >= 3 ? 'tip.heavy_rain' : 'tip.rain',
            $temperature <= -5 => 'tip.frost',
            $temperature <= 2 => 'tip.cold',
            $temperature >= 30 => 'tip.heat',
            $windKmh >= 40 || $condition === WeatherCondition::WIND => 'tip.wind',
            $condition === WeatherCondition::FOG => 'tip.fog',
            $night => 'tip.night',
            $condition === WeatherCondition::CLEAR && $temperature >= 22 => 'tip.sunny_warm',
            $condition === WeatherCondition::CLEAR => 'tip.sunny',
            $temperature <= 10 => 'tip.cloudy_cool',
            default => 'tip.cloudy',
        };
    }
}
