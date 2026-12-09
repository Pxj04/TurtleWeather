<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AlertRuleRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Regula alertu pogodowego uzytkownika. Prog trzymamy zawsze w jednostkach bazowych (C, mm, km/h).
 */
#[ORM\Entity(repositoryClass: AlertRuleRepository::class)]
#[ORM\Table(name: 'alert_rule')]
#[ORM\Index(name: 'idx_alert_rule_user_active', columns: ['user_id', 'is_active'])]
class AlertRule
{
    public const METRIC_TEMP = 'temp';
    public const METRIC_PRECIPITATION = 'precipitation';
    public const METRIC_WIND = 'wind';

    /** @var list<string> */
    public const METRICS = [self::METRIC_TEMP, self::METRIC_PRECIPITATION, self::METRIC_WIND];

    public const OP_LT = 'lt';
    public const OP_GT = 'gt';

    /** @var list<string> */
    public const OPERATORS = [self::OP_LT, self::OP_GT];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private City $city;

    #[ORM\Column(length: 16)]
    private string $metric = self::METRIC_TEMP;

    #[ORM\Column(length: 4)]
    private string $operator = self::OP_LT;

    #[ORM\Column]
    private float $threshold = 0.0;

    #[ORM\Column]
    private bool $isActive = true;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastTriggeredAt = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(User $user, City $city)
    {
        $this->user = $user;
        $this->city = $city;
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getCity(): City
    {
        return $this->city;
    }

    public function getMetric(): string
    {
        return $this->metric;
    }

    public function setMetric(string $metric): static
    {
        $this->metric = $metric;

        return $this;
    }

    public function getOperator(): string
    {
        return $this->operator;
    }

    public function setOperator(string $operator): static
    {
        $this->operator = $operator;

        return $this;
    }

    public function getThreshold(): float
    {
        return $this->threshold;
    }

    public function setThreshold(float $threshold): static
    {
        $this->threshold = round($threshold, 1);

        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;

        return $this;
    }

    public function getLastTriggeredAt(): ?\DateTimeImmutable
    {
        return $this->lastTriggeredAt;
    }

    public function setLastTriggeredAt(?\DateTimeImmutable $lastTriggeredAt): static
    {
        $this->lastTriggeredAt = $lastTriggeredAt?->setTimezone(new \DateTimeZone('UTC'));

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function matches(float $value): bool
    {
        return $this->operator === self::OP_LT
            ? $value < $this->threshold
            : $value > $this->threshold;
    }
}
