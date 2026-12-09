<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Notification;
use App\Entity\User;
use App\Repository\NotificationRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class NotificationExtension extends AbstractExtension
{
    public function __construct(
        private readonly Security $security,
        private readonly NotificationRepository $notifications,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('notification_menu', $this->menu(...)),
        ];
    }

    /**
     * @return array{unread: int, recent: list<Notification>}
     */
    public function menu(): array
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return ['unread' => 0, 'recent' => []];
        }

        return [
            'unread' => $this->notifications->countUnreadForUser($user),
            'recent' => $this->notifications->findRecentForUser($user, 6),
        ];
    }
}
