<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\User;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Po zalogowaniu przechodzimy na język zapisany w profilu (WF-32): /pl/… → /en/… i odwrotnie.
 */
final class LoginLocaleSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [LoginSuccessEvent::class => 'onLoginSuccess'];
    }

    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        $response = $event->getResponse();
        if (!$user instanceof User || !$response instanceof RedirectResponse) {
            return;
        }

        $url = preg_replace('#^((?:https?://[^/]+)?/)(pl|en)(?=/|$|\?)#', '${1}'.$user->getLocale(), $response->getTargetUrl(), 1);
        $response->setTargetUrl($url);
    }
}
