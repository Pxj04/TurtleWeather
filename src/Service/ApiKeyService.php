<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Obsluga klucza API uzytkownika (1 aktywny klucz, zapisujemy tylko hash SHA-256 i prefiks).
 */
final class ApiKeyService
{
    public const PREFIX = 'tw_';
    public const RATE_LIMIT_ANON = 60;
    public const RATE_LIMIT_KEY = 1000;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $users,
    ) {
    }

    /**
     * Generuje (lub zastepuje) klucz API i zwraca pelna wartosc do jednorazowego wyswietlenia.
     */
    public function generate(User $user): string
    {
        $rawKey = self::PREFIX . bin2hex(random_bytes(24));

        $user->setApiKeyHash(self::hash($rawKey));
        $user->setApiKeyPrefix(substr($rawKey, 0, 11));
        $this->em->flush();

        return $rawKey;
    }

    public function revoke(User $user): void
    {
        $user->setApiKeyHash(null);
        $user->setApiKeyPrefix(null);
        $this->em->flush();
    }

    /**
     * Szuka aktywnego uzytkownika po jawnym kluczu (do uzycia w publicznym API).
     */
    public function findUserByKey(string $rawKey): ?User
    {
        $rawKey = trim($rawKey);
        if ($rawKey === '' || !str_starts_with($rawKey, self::PREFIX)) {
            return null;
        }

        $user = $this->users->findOneBy(['apiKeyHash' => self::hash($rawKey)]);

        return $user instanceof User && !$user->isBlocked() ? $user : null;
    }

    public static function hash(string $rawKey): string
    {
        return hash('sha256', $rawKey);
    }
}
