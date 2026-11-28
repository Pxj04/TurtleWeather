<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ForecastSource;
use App\Enum\WeatherCondition;
use App\Repository\ForecastRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ForecastRepository::class)]
#[ORM\Table(name: 'forecast')]
#[ORM\UniqueConstraint(name: 'uniq_forecast_station_time', columns: ['station_id', 'forecast_at'])]
#[ORM\Index(name: 'idx_forecast_at', columns: ['forecast_at'])]
#[ORM\HasLifecycleCallbacks]
class Forecast
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Station $station;

    #[ORM\Column]
    private \DateTimeImmutable $forecastAt;

    #[ORM\Column]
    private float $temperature = 0.0;

    #[ORM\Column]
    private float $feelsLike = 0.0;

    #[ORM\Column]
    private int $humidity = 0;

    #[ORM\Column]
    private int $pressure = 1013;

    #[ORM\Column]
    private float $windSpeed = 0.0;

    #[ORM\Column]
    private float $precipitation = 0.0;

    #[ORM\Column(length: 16, enumType: WeatherCondition::class)]
    private WeatherCondition $condition = WeatherCondition::CLEAR;

    #[ORM\Column(length: 16, enumType: ForecastSource::class)]
    private ForecastSource $source = ForecastSource::API;

    #[ORM\Column]
    private bool $isLocked = false;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(Station $station, \DateTimeImmutable $forecastAt)
    {
        $utc = new \DateTimeZone('UTC');
        $this->station = $station;
        $this->forecastAt = $forecastAt->setTimezone($utc);
        $this->updatedAt = new \DateTimeImmutable('now', $utc);
    }

    #[ORM\PreUpdate]
    public function touchUpdatedAt(): void
    {
        $this->updatedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStation(): Station
    {
        return $this->station;
    }

    public function setStation(Station $station): static
    {
        $this->station = $station;

        return $this;
    }

    public function getForecastAt(): \DateTimeImmutable
    {
        return $this->forecastAt;
    }

    public function setForecastAt(\DateTimeImmutable $forecastAt): static
    {
        $this->forecastAt = $forecastAt->setTimezone(new \DateTimeZone('UTC'));

        return $this;
    }

    public function getTemperature(): float
    {
        return $this->temperature;
    }

    public function setTemperature(float $temperature): static
    {
        $this->temperature = $temperature;

        return $this;
    }

    public function getFeelsLike(): float
    {
        return $this->feelsLike;
    }

    public function setFeelsLike(float $feelsLike): static
    {
        $this->feelsLike = $feelsLike;

        return $this;
    }

    public function getHumidity(): int
    {
        return $this->humidity;
    }

    public function setHumidity(int $humidity): static
    {
        $this->humidity = $humidity;

        return $this;
    }

    public function getPressure(): int
    {
        return $this->pressure;
    }

    public function setPressure(int $pressure): static
    {
        $this->pressure = $pressure;

        return $this;
    }

    public function getWindSpeed(): float
    {
        return $this->windSpeed;
    }

    public function setWindSpeed(float $windSpeed): static
    {
        $this->windSpeed = $windSpeed;

        return $this;
    }

    public function getPrecipitation(): float
    {
        return $this->precipitation;
    }

    public function setPrecipitation(float $precipitation): static
    {
        $this->precipitation = $precipitation;

        return $this;
    }

    public function getCondition(): WeatherCondition
    {
        return $this->condition;
    }

    public function setCondition(WeatherCondition $condition): static
    {
        $this->condition = $condition;

        return $this;
    }

    public function getSource(): ForecastSource
    {
        return $this->source;
    }

    public function setSource(ForecastSource $source): static
    {
        $this->source = $source;

        return $this;
    }

    public function isLocked(): bool
    {
        return $this->isLocked;
    }

    public function setIsLocked(bool $isLocked): static
    {
        $this->isLocked = $isLocked;

        return $this;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(\DateTimeImmutable $updatedAt): static
    {
        $this->updatedAt = $updatedAt->setTimezone(new \DateTimeZone('UTC'));

        return $this;
    }
}
