<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Country;
use App\Repository\WeatherWarningRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: WeatherWarningRepository::class)]
#[ORM\Table(name: 'weather_warning')]
#[ORM\Index(name: 'idx_warning_active', columns: ['country', 'starts_at', 'ends_at'])]
class WeatherWarning
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $author = null;

    #[ORM\Column(length: 2, enumType: Country::class)]
    private Country $country = Country::PL;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $region = null;

    #[ORM\Column(length: 32)]
    private string $type = 'storm';

    #[ORM\Column(type: Types::SMALLINT)]
    private int $level = 1;

    #[ORM\Column]
    private \DateTimeImmutable $startsAt;

    #[ORM\Column]
    private \DateTimeImmutable $endsAt;

    #[ORM\Column(length: 160)]
    private string $titlePl = '';

    #[ORM\Column(length: 160)]
    private string $titleEn = '';

    #[ORM\Column(type: Types::TEXT)]
    private string $descriptionPl = '';

    #[ORM\Column(type: Types::TEXT)]
    private string $descriptionEn = '';

    public function __construct()
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->startsAt = $now;
        $this->endsAt = $now->modify('+24 hours');
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAuthor(): ?User
    {
        return $this->author;
    }

    public function setAuthor(?User $author): static
    {
        $this->author = $author;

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

    public function getRegion(): ?string
    {
        return $this->region;
    }

    public function setRegion(?string $region): static
    {
        $this->region = $region;

        return $this;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getLevel(): int
    {
        return $this->level;
    }

    public function setLevel(int $level): static
    {
        $this->level = $level;

        return $this;
    }

    public function getStartsAt(): \DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function setStartsAt(\DateTimeImmutable $startsAt): static
    {
        $this->startsAt = $startsAt->setTimezone(new \DateTimeZone('UTC'));

        return $this;
    }

    public function getEndsAt(): \DateTimeImmutable
    {
        return $this->endsAt;
    }

    public function setEndsAt(\DateTimeImmutable $endsAt): static
    {
        $this->endsAt = $endsAt->setTimezone(new \DateTimeZone('UTC'));

        return $this;
    }

    public function getTitlePl(): string
    {
        return $this->titlePl;
    }

    public function setTitlePl(string $titlePl): static
    {
        $this->titlePl = $titlePl;

        return $this;
    }

    public function getTitleEn(): string
    {
        return $this->titleEn;
    }

    public function setTitleEn(string $titleEn): static
    {
        $this->titleEn = $titleEn;

        return $this;
    }

    public function getTitle(string $locale = 'pl'): string
    {
        return $locale === 'en' ? $this->titleEn : $this->titlePl;
    }

    public function getDescriptionPl(): string
    {
        return $this->descriptionPl;
    }

    public function setDescriptionPl(string $descriptionPl): static
    {
        $this->descriptionPl = $descriptionPl;

        return $this;
    }

    public function getDescriptionEn(): string
    {
        return $this->descriptionEn;
    }

    public function setDescriptionEn(string $descriptionEn): static
    {
        $this->descriptionEn = $descriptionEn;

        return $this;
    }

    public function getDescription(string $locale = 'pl'): string
    {
        return $locale === 'en' ? $this->descriptionEn : $this->descriptionPl;
    }

    public function isActiveAt(?\DateTimeImmutable $at = null): bool
    {
        $utc = new \DateTimeZone('UTC');
        $at = ($at ?? new \DateTimeImmutable('now', $utc))->setTimezone($utc);

        return $this->startsAt <= $at && $at <= $this->endsAt;
    }
}
