<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Admin\ListQuery;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Zarządzanie użytkownikami (WF-36): zmiana roli, blokowanie i usuwanie kont.
 * Nadawanie roli administratora innym użytkownikom (WF-26).
 *
 * Każda akcja to POST z tokenem CSRF (WNF-08), a usunięcie wymaga potwierdzenia (WF-38).
 * Administrator nie może zmienić roli, zablokować ani usunąć samego siebie — dzięki temu
 * w systemie zawsze zostaje co najmniej jeden administrator.
 */
#[Route('/{_locale}/admin/users', requirements: ['_locale' => 'pl|en', 'id' => '\d+'])]
#[IsGranted('ROLE_ADMIN')]
final class UserController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AuditLogger $audit,
    ) {
    }

    #[Route('', name: 'admin_users', methods: ['GET'])]
    public function index(Request $request, UserRepository $users): Response
    {
        $list = ListQuery::fromRequest($request, UserRepository::SORTABLE, 'desc', [
            'role' => ['admin', 'user'],
            'status' => ['active', 'blocked'],
        ]);

        return $this->render('admin/users/index.html.twig', [
            'list' => $list,
            'page' => $users->findPage($list),
            'stats' => $users->stats(),
        ]);
    }

    #[Route('/{id}/role', name: 'admin_user_role', methods: ['POST'])]
    public function toggleAdmin(User $user, Request $request): Response
    {
        if (($error = $this->guard($user, $request)) !== null) {
            return $error;
        }

        $makeAdmin = !$user->isAdmin();
        $user->setAdmin($makeAdmin);
        $this->audit->log($makeAdmin ? 'user.grant_admin' : 'user.revoke_admin', 'user', $user->getId(), $user->getEmail());
        $this->em->flush();

        $this->addFlash('success', $makeAdmin ? 'admin.users.flash.granted' : 'admin.users.flash.revoked');

        return $this->backToList($request);
    }

    #[Route('/{id}/block', name: 'admin_user_block', methods: ['POST'])]
    public function toggleBlock(User $user, Request $request): Response
    {
        if (($error = $this->guard($user, $request)) !== null) {
            return $error;
        }

        $block = !$user->isBlocked();
        $user->setIsBlocked($block);
        $this->audit->log($block ? 'user.block' : 'user.unblock', 'user', $user->getId(), $user->getEmail());
        $this->em->flush();

        $this->addFlash('success', $block ? 'admin.users.flash.blocked' : 'admin.users.flash.unblocked');

        return $this->backToList($request);
    }

    #[Route('/{id}/delete', name: 'admin_user_delete', methods: ['POST'])]
    public function delete(User $user, Request $request): Response
    {
        if (($error = $this->guard($user, $request)) !== null) {
            return $error;
        }

        $this->audit->log('user.delete', 'user', $user->getId(), $user->getEmail());
        $this->em->remove($user);
        $this->em->flush();

        $this->addFlash('success', 'admin.users.flash.deleted');

        return $this->backToList($request);
    }

    /** Wspólne sprawdzenia: poprawny token CSRF i zakaz zmian na własnym koncie. */
    private function guard(User $user, Request $request): ?Response
    {
        if (!$this->isCsrfTokenValid('admin-user-'.$user->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'admin.error.csrf');

            return $this->backToList($request);
        }
        if ($user === $this->getUser()) {
            $this->addFlash('error', 'admin.users.error.self');

            return $this->backToList($request);
        }

        return null;
    }

    /** Wraca na listę z tym samym wyszukiwaniem, sortowaniem i stroną. */
    private function backToList(Request $request): RedirectResponse
    {
        $params = array_intersect_key($request->query->all(), array_flip(['q', 'sort', 'dir', 'page', 'role', 'status']));

        return $this->redirectToRoute('admin_users', $params, Response::HTTP_SEE_OTHER);
    }
}
