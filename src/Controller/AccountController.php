<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Form\ChangePasswordFormType;
use App\Form\PreferencesFormType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Ustawienia konta (jak na GitHubie): menu sekcji po lewej, treść wybranej sekcji po prawej.
 *  - Profil:       informacje o koncie
 *  - Preferencje:  jednostki i język (WF-32)
 *  - Hasło:        zmiana hasła (WF-27)
 *  - Usuń konto:   usunięcie konta (WF-27)
 * Sekcje z innych ticketów (żółw, klucz API) dopisujemy w account/_layout.html.twig.
 */
#[Route('/{_locale}/account', requirements: ['_locale' => 'pl|en'])]
#[IsGranted('ROLE_USER')]
final class AccountController extends AbstractController
{
    #[Route('', name: 'app_account', methods: ['GET'])]
    public function profile(): Response
    {
        return $this->render('account/profile.html.twig');
    }

    /** Jednostki i język (WF-32). */
    #[Route('/preferences', name: 'app_account_preferences', methods: ['GET', 'POST'])]
    public function preferences(Request $request, EntityManagerInterface $em): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $form = $this->createForm(PreferencesFormType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();
            $this->addFlash('success', 'account.flash.prefs_saved');

            // Strona od razu w wybranym języku.
            return $this->redirectToRoute('app_account_preferences', ['_locale' => $user->getLocale()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('account/preferences.html.twig', ['form' => $form]);
    }

    #[Route('/password', name: 'app_account_password', methods: ['GET', 'POST'])]
    public function password(Request $request, UserPasswordHasherInterface $hasher, EntityManagerInterface $em): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $form = $this->createForm(ChangePasswordFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user->setPassword($hasher->hashPassword($user, (string) $form->get('newPassword')->getData()));
            $em->flush();
            $this->addFlash('success', 'account.flash.password_changed');

            return $this->redirectToRoute('app_account_password', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('account/password.html.twig', ['passwordForm' => $form], new Response(
            status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        ));
    }

    #[Route('/delete', name: 'app_account_danger', methods: ['GET'])]
    public function danger(): Response
    {
        return $this->render('account/delete.html.twig');
    }

    #[Route('/delete', name: 'app_account_delete', methods: ['POST'])]
    public function delete(Request $request, EntityManagerInterface $em, Security $security, UserPasswordHasherInterface $hasher): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if (!$this->isCsrfTokenValid('delete-account', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'account.error.csrf');

            return $this->redirectToRoute('app_account_danger', status: Response::HTTP_SEE_OTHER);
        }
        if (!$hasher->isPasswordValid($user, (string) $request->request->get('password'))) {
            $this->addFlash('error', 'account.error.delete_password');

            return $this->redirectToRoute('app_account_danger', status: Response::HTTP_SEE_OTHER);
        }

        $security->logout(false);
        $em->remove($em->getReference(User::class, $user->getId()));
        $em->flush();
        $request->getSession()->invalidate();
        $request->getSession()->getFlashBag()->add('success', 'account.flash.deleted');

        return $this->redirectToRoute('app_home', status: Response::HTTP_SEE_OTHER);
    }
}
