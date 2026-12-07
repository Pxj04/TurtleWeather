<?php

declare(strict_types=1);

namespace App\Admin;

use App\Entity\Forecast;
use App\Entity\Station;
use App\Enum\ForecastSource;
use App\Enum\WeatherCondition;

/**
 * Dane z formularza prognozy (WF-35). Encja Forecast wymaga stacji i godziny już w konstruktorze,
 * więc formularz wypełnia ten prosty obiekt, a dopiero potem przepisujemy go do encji.
 */
final class ForecastData
{
    public ?Station $station = null;
    public ?\DateTimeImmutable $forecastAt = null;
    public WeatherCondition $condition = WeatherCondition::CLOUDS;
    public ?float $temperature = null;
    public ?float $feelsLike = null;
    public ?float $windSpeed = 0.0;
    public ?float $precipitation = 0.0;
    public ?int $humidity = 70;
    public ?int $pressure = 1013;
    /** Ręcznie zmienioną prognozę domyślnie blokujemy, żeby import jej nie nadpisał (WF-35, WF-42). */
    public bool $isLocked = true;

    public static function fromForecast(Forecast $f): self
    {
        $d = new self();
        $d->station = $f->getStation();
        $d->forecastAt = $f->getForecastAt();
        $d->condition = $f->getCondition();
        $d->temperature = $f->getTemperature();
        $d->feelsLike = $f->getFeelsLike();
        $d->windSpeed = $f->getWindSpeed();
        $d->precipitation = $f->getPrecipitation();
        $d->humidity = $f->getHumidity();
        $d->pressure = $f->getPressure();
        // Edytujesz prognozę z API/generatora → po zapisie będzie „ręczna”, więc proponujemy blokadę.
        $d->isLocked = $f->getSource() === ForecastSource::MANUAL ? $f->isLocked() : true;

        return $d;
    }

    /** Tworzy nową prognozę albo nadpisuje istniejącą; źródło zawsze = administrator. */
    public function applyTo(?Forecast $f): Forecast
    {
        \assert($this->station !== null && $this->forecastAt !== null);

        $f ??= new Forecast($this->station, $this->forecastAt);

        return $f->setStation($this->station)
            ->setForecastAt($this->forecastAt->setTimezone(new \DateTimeZone('UTC')))
            ->setCondition($this->condition)
            ->setTemperature((float) $this->temperature)
            ->setFeelsLike((float) $this->feelsLike)
            ->setWindSpeed((float) $this->windSpeed)
            ->setPrecipitation((float) $this->precipitation)
            ->setHumidity((int) $this->humidity)
            ->setPressure((int) $this->pressure)
            ->setSource(ForecastSource::MANUAL)
            ->setIsLocked($this->isLocked);
    }
}
