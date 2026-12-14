<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AuditLog;
use App\Entity\Station;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Zapisuje zmiany wykonane w panelu administratora (WF-39: kto, kiedy, co zmienił).
 * Wpis trafia do bazy razem z najbliższym flush(), czyli w tej samej transakcji co sama zmiana.
 * Przy edycji podaj encję ($entity) — zapiszemy, które pola zmieniły się z jakiej wartości na jaką.
 */
final class AuditLogger
{
    /** Pola techniczne, których nie pokazujemy w historii. */
    private const SKIP = ['searchName', 'updatedAt', 'createdAt', 'password', 'apiKeyHash'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    public function log(string $action, string $subjectType, ?int $subjectId, string $subjectLabel, ?object $entity = null): void
    {
        $actor = $this->security->getUser();

        $this->em->persist(new AuditLog(
            $actor instanceof User ? $actor : null,
            $action,
            $subjectType,
            $subjectId,
            $subjectLabel,
            $entity !== null ? $this->changes($entity) : null,
        ));
    }

    /** @return array<string, array{0: mixed, 1: mixed}> */
    private function changes(object $entity): array
    {
        $uow = $this->em->getUnitOfWork();
        $uow->computeChangeSets();

        $out = [];
        foreach ($uow->getEntityChangeSet($entity) as $field => [$old, $new]) {
            if (\in_array($field, self::SKIP, true)) {
                continue;
            }
            $old = self::plain($old);
            $new = self::plain($new);
            if ($old !== $new) {
                $out[$field] = [self::short($old), self::short($new)];
            }
        }

        return $out;
    }

    /** Wartość do zapisania w JSON-ie: data jako tekst (UTC), enum jako wartość, stacja jako kod. */
    private static function plain(mixed $v): mixed
    {
        return match (true) {
            $v instanceof \DateTimeInterface => \DateTimeImmutable::createFromInterface($v)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i'),
            $v instanceof \BackedEnum => $v->value,
            $v instanceof Station => $v->getCode(),
            \is_float($v) => round($v, 5),
            default => $v,
        };
    }

    /** Długie opisy (np. treść ostrzeżenia) skracamy, żeby historia była czytelna. */
    private static function short(mixed $v): mixed
    {
        return \is_string($v) && mb_strlen($v) > 120 ? mb_substr($v, 0, 117).'…' : $v;
    }
}
