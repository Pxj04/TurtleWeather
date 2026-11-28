<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Form\ChangePasswordFormType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Konto użytkownika: zmiana hasła i usunięcie konta (WF-27).
 * Ulubione, alerty, żółw i klucze API (SRS 3.9) dojdą później.
 */
#[Route('/{_locale}/account', requirements: ['_locale' => 'pl|en'])]
#[IsGranted('ROLE_USER')]
final class AccountController extends AbstractController
{
    #[Route('', name: 'app_account')]
    public function index(Request $request, UserPasswordHasherInterface $hasher, EntityManagerInterface $em): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $form = $this->createForm(ChangePasswordFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user->setPassword($hasher->hashPassword($user, (string) $form->get('newPassword')->getData()));
            $em->flush();
            $this->addFlash('success', 'account.flash.password_changed');

            return $this->redirectToRoute('app_account');
        }

        return $this->render('account/index.html.twig', ['passwordForm' => $form]);
    }

    #[Route('/delete', name: 'app_account_delete', methods: ['POST'])]
    public function delete(Request $request, EntityManagerInterface $em, Security $security, UserPasswordHasherInterface $hasher): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if (!$this->isCsrfTokenValid('delete-account', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'account.error.csrf');

            return $this->redirectToRoute('app_account');
        }
        if (!$hasher->isPasswordValid($user, (string) $request->request->get('password'))) {
            $this->addFlash('error', 'account.error.delete_password');

            return $this->redirectToRoute('app_account');
        }

        $security->logout(false);
        $em->remove($em->getReference(User::class, $user->getId()));
        $em->flush();
        $request->getSession()->invalidate();
        $request->getSession()->getFlashBag()->add('success', 'account.flash.deleted');

        return $this->redirectToRoute('app_home');
    }
}
