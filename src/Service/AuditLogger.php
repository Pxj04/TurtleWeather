<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AuditLog;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Zapisuje zmiany wykonane w panelu administratora (WF-39).
 * Wpis trafia do bazy razem z najbliższym flush(), czyli w tej samej transakcji co sama zmiana.
 */
final class AuditLogger
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    public function log(string $action, string $subjectType, ?int $subjectId, string $subjectLabel): void
    {
        $actor = $this->security->getUser();

        $this->em->persist(new AuditLog(
            $actor instanceof User ? $actor : null,
            $action,
            $subjectType,
            $subjectId,
            $subjectLabel,
        ));
    }
}
