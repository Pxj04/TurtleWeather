<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Country;
use App\Repository\CityRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CityRepository::class)]
#[ORM\Table(name: 'city')]
#[ORM\Index(name: 'idx_city_search_name', columns: ['search_name'])]
#[ORM\Index(name: 'idx_city_country', columns: ['country'])]
class City
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(unique: true, nullable: true)]
    private ?int $geonamesId = null;

    #[ORM\Column(length: 2, enumType: Country::class)]
    private Country $country = Country::PL;

    #[ORM\Column(length: 120)]
    private string $region = '';

    #[ORM\Column(length: 120)]
    private string $namePl = '';

    #[ORM\Column(length: 120)]
    private string $nameEn = '';

    #[ORM\Column(length: 255)]
    private string $searchName = '';

    #[ORM\Column]
    private float $latitude = 0.0;

    #[ORM\Column]
    private float $longitude = 0.0;

    #[ORM\Column]
    private int $population = 0;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getGeonamesId(): ?int
    {
        return $this->geonamesId;
    }

    public function setGeonamesId(?int $geonamesId): static
    {
        $this->geonamesId = $geonamesId;

        return $this;
    }

    public function getCountry(): Country
    {
        return $this->country;
    }

    public function setCountry(Country $country): static
    {
        $this->country = $country;

        return $this;
    }

    public function getRegion(): string
    {
        return $this->region;
    }

    public function setRegion(string $region): static
    {
        $this->region = $region;

        return $this;
    }

    public function getNamePl(): string
    {
        return $this->namePl;
    }

    public function setNamePl(string $namePl): static
    {
        $this->namePl = $namePl;

        return $this;
    }

    public function getNameEn(): string
    {
        return $this->nameEn;
    }

    public function setNameEn(string $nameEn): static
    {
        $this->nameEn = $nameEn;

        return $this;
    }

    public function getName(string $locale = 'pl'): string
    {
        return $locale === 'en' ? $this->nameEn : $this->namePl;
    }

    public function getSearchName(): string
    {
        return $this->searchName;
    }

    public function setSearchName(string $searchName): static
    {
        $this->searchName = $searchName;

        return $this;
    }

    public function getLatitude(): float
    {
        return $this->latitude;
    }

    public function setLatitude(float $latitude): static
    {
        $this->latitude = $latitude;

        return $this;
    }

    public function getLongitude(): float
    {
        return $this->longitude;
    }

    public function setLongitude(float $longitude): static
    {
        $this->longitude = $longitude;

        return $this;
    }

    public function getPopulation(): int
    {
        return $this->population;
    }

    public function setPopulation(int $population): static
    {
        $this->population = $population;

        return $this;
    }
}
