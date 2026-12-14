<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AuditLogRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Wpis dziennika zmian w panelu administratora (WF-39: kto, kiedy, co zmienił).
 * Nazwę i e-mail autora zapisujemy też jako tekst, żeby wpis został czytelny po usunięciu konta.
 */
#[ORM\Entity(repositoryClass: AuditLogRepository::class)]
#[ORM\Index(name: 'idx_audit_created', columns: ['created_at'])]
class AuditLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $actor = null;

    #[ORM\Column(length: 255)]
    private string $actorLabel;

    /** Np. "user.grant_admin", "user.block", "forecast.update". Tłumaczone w widoku (audit.action.*). */
    #[ORM\Column(length: 40)]
    private string $action;

    /** Czego dotyczy zmiana, np. "user", "forecast". */
    #[ORM\Column(length: 40)]
    private string $subjectType;

    #[ORM\Column(nullable: true)]
    private ?int $subjectId;

    /** Czytelny opis obiektu w chwili zmiany (np. e-mail użytkownika). */
    #[ORM\Column(length: 255)]
    private string $subjectLabel;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** Zmienione pola przy edycji: ['pole' => [stara, nowa]] (WF-39 „co zmienił”). @var array<string, array{0: mixed, 1: mixed}>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $changes = null;

    public function __construct(?User $actor, string $action, string $subjectType, ?int $subjectId, string $subjectLabel, ?array $changes = null)
    {
        $this->actor = $actor;
        $this->actorLabel = mb_substr($actor !== null ? \sprintf('%s <%s>', $actor->getName(), $actor->getEmail()) : 'system', 0, 255);
        $this->action = $action;
        $this->subjectType = $subjectType;
        $this->subjectId = $subjectId;
        $this->subjectLabel = mb_substr($subjectLabel, 0, 255);
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->changes = $changes ?: null;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getActor(): ?User
    {
        return $this->actor;
    }

    public function getActorLabel(): string
    {
        return $this->actorLabel;
    }

    public function getAction(): string
    {
        return $this->action;
    }

    public function getSubjectType(): string
    {
        return $this->subjectType;
    }

    public function getSubjectId(): ?int
    {
        return $this->subjectId;
    }

    public function getSubjectLabel(): string
    {
        return $this->subjectLabel;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** @return array<string, array{0: mixed, 1: mixed}>|null */
    public function getChanges(): ?array
    {
        return $this->changes;
    }
}
