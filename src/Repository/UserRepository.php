<?php

declare(strict_types=1);

namespace App\Repository;

use App\Admin\ListQuery;
use App\Admin\Page;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    public const SORTABLE = ['createdAt', 'name', 'email'];

    /**
     * Lista użytkowników w panelu (WF-36, WF-37): szukanie po nazwie / e-mailu,
     * filtr roli (admin/user) i statusu (active/blocked), sortowanie i stronicowanie.
     *
     * @return Page<User>
     */
    public function findPage(ListQuery $list): Page
    {
        $qb = $this->createQueryBuilder('u');

        if ($list->search !== '') {
            $qb->andWhere('LOWER(u.name) LIKE :q OR u.email LIKE :q')
                ->setParameter('q', '%'.mb_strtolower($list->search).'%');
        }

        // Role są w kolumnie JSON, której DQL nie przeszuka — bierzemy id administratorów zapytaniem SQL
        // (administratorów jest kilku, więc lista jest krótka).
        $role = $list->filter('role');
        if ($role !== null) {
            $adminIds = $this->adminIds() ?: [0];
            $qb->andWhere($role === 'admin' ? 'u.id IN (:admins)' : 'u.id NOT IN (:admins)')
                ->setParameter('admins', $adminIds);
        }
        match ($list->filter('status')) {
            'active' => $qb->andWhere('u.isBlocked = false'),
            'blocked' => $qb->andWhere('u.isBlocked = true'),
            default => null,
        };

        $qb->orderBy('u.'.$list->sort, $list->direction)->addOrderBy('u.id', 'ASC');

        return Page::fromQuery($qb, $list);
    }

    /** @return list<int> */
    public function adminIds(): array
    {
        return array_map('intval', $this->getEntityManager()->getConnection()->fetchFirstColumn(
            "SELECT id FROM app_user WHERE CAST(roles AS TEXT) LIKE '%\"ROLE_ADMIN\"%'"
        ));
    }

    /** @return array{total: int, admins: int, blocked: int} */
    public function stats(): array
    {
        $conn = $this->getEntityManager()->getConnection();

        return array_map('intval', $conn->fetchAssociative(
            "SELECT COUNT(*) AS total,
                    COUNT(*) FILTER (WHERE CAST(roles AS TEXT) LIKE '%\"ROLE_ADMIN\"%') AS admins,
                    COUNT(*) FILTER (WHERE is_blocked) AS blocked
             FROM app_user"
        ) ?: ['total' => 0, 'admins' => 0, 'blocked' => 0]);
    }

    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->flush();
    }
}
