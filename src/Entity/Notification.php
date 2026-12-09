<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\NotificationRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Powiadomienie po przekroczeniu progu alertu (starsze niz 30 dni sa czyszczone).
 */
#[ORM\Entity(repositoryClass: NotificationRepository::class)]
#[ORM\Table(name: 'notification')]
#[ORM\Index(name: 'idx_notification_user_read', columns: ['user_id', 'is_read', 'created_at'])]
#[ORM\Index(name: 'idx_notification_created', columns: ['created_at'])]
class Notification
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?AlertRule $alertRule = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?City $city = null;

    #[ORM\Column(length: 16)]
    private string $metric;

    #[ORM\Column(length: 4)]
    private string $operator;

    #[ORM\Column]
    private float $threshold;

    #[ORM\Column]
    private float $measuredValue;

    #[ORM\Column]
    private \DateTimeImmutable $forecastAt;

    #[ORM\Column]
    private bool $isRead = false;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        User $user,
        ?AlertRule $alertRule,
        ?City $city,
        string $metric,
        string $operator,
        float $threshold,
        float $measuredValue,
        \DateTimeImmutable $forecastAt,
    ) {
        $utc = new \DateTimeZone('UTC');
        $this->user = $user;
        $this->alertRule = $alertRule;
        $this->city = $city;
        $this->metric = $metric;
        $this->operator = $operator;
        $this->threshold = round($threshold, 1);
        $this->measuredValue = round($measuredValue, 1);
        $this->forecastAt = $forecastAt->setTimezone($utc);
        $this->createdAt = new \DateTimeImmutable('now', $utc);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getAlertRule(): ?AlertRule
    {
        return $this->alertRule;
    }

    public function getCity(): ?City
    {
        return $this->city;
    }

    public function getMetric(): string
    {
        return $this->metric;
    }

    public function getOperator(): string
    {
        return $this->operator;
    }

    public function getThreshold(): float
    {
        return $this->threshold;
    }

    public function getMeasuredValue(): float
    {
        return $this->measuredValue;
    }

    public function getForecastAt(): \DateTimeImmutable
    {
        return $this->forecastAt;
    }

    public function isRead(): bool
    {
        return $this->isRead;
    }

    public function setIsRead(bool $isRead): static
    {
        $this->isRead = $isRead;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
