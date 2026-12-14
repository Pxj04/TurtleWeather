<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Service\ApiKeyService;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

final class ApiRateLimiter
{
    public function __construct(
        private readonly ApiKeyService $keys,
        private readonly RateLimiterFactoryInterface $apiGuestLimiter,
        private readonly RateLimiterFactoryInterface $apiUserLimiter,
    ) {
    }

    #[AsEventListener]
    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !str_starts_with((string) $request->attributes->get('_route'), 'api_')) {
            return;
        }

        $key = $request->headers->get('X-API-Key');
        $user = $key !== null ? $this->keys->findUserByKey($key) : null;
        $limiter = $user
            ? $this->apiUserLimiter->create((string) $user->getId())
            : $this->apiGuestLimiter->create($request->getClientIp());
        $limit = $limiter->consume();
        $request->attributes->set('_api_limit', $limit);

        if (!$limit->isAccepted()) {
            $event->setResponse(new JsonResponse(['error' => 'Rate limit exceeded'], 429, [
                'Retry-After' => max(1, $limit->getRetryAfter()->getTimestamp() - time()),
            ]));
        } elseif ($key !== null && !$user) {
            $event->setResponse(new JsonResponse(['error' => 'Invalid API key'], 401));
        }
    }

    #[AsEventListener]
    public function onResponse(ResponseEvent $event): void
    {
        if ($limit = $event->getRequest()->attributes->get('_api_limit')) {
            $headers = $event->getResponse()->headers;
            $headers->set('X-RateLimit-Limit', (string) $limit->getLimit());
            $headers->set('X-RateLimit-Remaining', (string) $limit->getRemainingTokens());
        }
    }
}
