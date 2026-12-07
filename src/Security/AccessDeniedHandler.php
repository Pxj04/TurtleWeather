<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Authorization\AccessDeniedHandlerInterface;
use Twig\Environment;

/**
 * Zalogowany użytkownik bez uprawnień (np. zwykły użytkownik w /admin — WNF-07)
 * widzi stronę „Nie masz dostępu” w stylu aplikacji zamiast technicznej strony błędu.
 * (Niezalogowany gość jest przekierowywany na logowanie.)
 */
final class AccessDeniedHandler implements AccessDeniedHandlerInterface
{
    public function __construct(private readonly Environment $twig)
    {
    }

    public function handle(Request $request, AccessDeniedException $accessDeniedException): ?Response
    {
        return new Response($this->twig->render('error/403.html.twig'), Response::HTTP_FORBIDDEN);
    }
}
