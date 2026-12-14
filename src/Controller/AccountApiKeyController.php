<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\ApiKeyService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/{_locale}/account/api-key', requirements: ['_locale' => 'pl|en'])]
#[IsGranted('ROLE_USER')]
final class AccountApiKeyController extends AbstractController
{
    #[Route('', name: 'app_account_api_key', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $once = $request->getSession()->getFlashBag()->get('api_key_once');

        $response = $this->render('account/api_key.html.twig', [
            'newKey' => $once[0] ?? null,
            'limitAnon' => ApiKeyService::RATE_LIMIT_ANON,
            'limitKey' => ApiKeyService::RATE_LIMIT_KEY,
        ]);
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    #[Route('/generate', name: 'app_account_api_key_generate', methods: ['POST'])]
    public function generate(Request $request, ApiKeyService $apiKeys): Response
    {
        if (!$this->isCsrfTokenValid('api-key-generate', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'account.error.csrf');

            return $this->redirectToRoute('app_account_api_key', status: Response::HTTP_SEE_OTHER);
        }

        /** @var User $user */
        $user = $this->getUser();
        $hadKey = $user->getApiKeyPrefix() !== null;
        $rawKey = $apiKeys->generate($user);

        // Pelny klucz pokazujemy tylko raz po przekierowaniu.
        $request->getSession()->getFlashBag()->add('api_key_once', $rawKey);
        $this->addFlash('success', $hadKey ? 'account.api_key.flash.regenerated' : 'account.api_key.flash.generated');

        return $this->redirectToRoute('app_account_api_key', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/revoke', name: 'app_account_api_key_revoke', methods: ['POST'])]
    public function revoke(Request $request, ApiKeyService $apiKeys): Response
    {
        if (!$this->isCsrfTokenValid('api-key-revoke', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'account.error.csrf');

            return $this->redirectToRoute('app_account_api_key', status: Response::HTTP_SEE_OTHER);
        }

        /** @var User $user */
        $user = $this->getUser();
        if ($user->getApiKeyPrefix() !== null) {
            $apiKeys->revoke($user);
            $this->addFlash('success', 'account.api_key.flash.revoked');
        }

        return $this->redirectToRoute('app_account_api_key', status: Response::HTTP_SEE_OTHER);
    }
}
