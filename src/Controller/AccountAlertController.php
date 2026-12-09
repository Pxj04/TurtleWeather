<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\AlertRule;
use App\Entity\City;
use App\Entity\User;
use App\Repository\AlertRuleRepository;
use App\Repository\CityRepository;
use App\Repository\NotificationRepository;
use App\Service\AlertEvaluator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/{_locale}/account/alerts', requirements: ['_locale' => 'pl|en'])]
#[IsGranted('ROLE_USER')]
final class AccountAlertController extends AbstractController
{
    private const MAX_RULES_PER_USER = 20;

    #[Route('', name: 'app_account_alerts', methods: ['GET'])]
    public function index(
        Request $request,
        AlertRuleRepository $rules,
        NotificationRepository $notifications,
        CityRepository $cities,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $locale = $request->getLocale();

        $favCities = $user->getFavoriteCities()->toArray();
        usort($favCities, static fn (City $a, City $b): int => strcmp(mb_strtolower($a->getName($locale)), mb_strtolower($b->getName($locale))));
        $favIds = array_fill_keys(array_map(static fn (City $c): int => (int) $c->getId(), $favCities), true);

        $allCities = $cities->findBy([], [$locale === 'en' ? 'nameEn' : 'namePl' => 'ASC']);
        $otherCities = array_values(array_filter($allCities, static fn (City $c): bool => !isset($favIds[$c->getId()])));

        return $this->render('account/alerts.html.twig', [
            'rules' => $rules->findForUser($user),
            'notifications' => $notifications->findRecentForUser($user, 30),
            'unreadCount' => $notifications->countUnreadForUser($user),
            'favoriteCities' => $favCities,
            'otherCities' => $otherCities,
            'maxRules' => self::MAX_RULES_PER_USER,
        ]);
    }

    #[Route('/create', name: 'app_account_alert_create', methods: ['POST'])]
    public function create(
        Request $request,
        CityRepository $cities,
        AlertRuleRepository $rules,
        AlertEvaluator $evaluator,
        EntityManagerInterface $em,
    ): Response {
        if (!$this->isCsrfTokenValid('alert-create', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'account.error.csrf');

            return $this->redirectToRoute('app_account_alerts', status: Response::HTTP_SEE_OTHER);
        }

        /** @var User $user */
        $user = $this->getUser();

        if (\count($rules->findForUser($user)) >= self::MAX_RULES_PER_USER) {
            $this->addFlash('error', 'alerts.error.limit');

            return $this->redirectToRoute('app_account_alerts', status: Response::HTTP_SEE_OTHER);
        }

        $city = $cities->find($request->request->getInt('city'));
        $metric = (string) $request->request->get('metric');
        $operator = (string) $request->request->get('operator');
        $rawThreshold = str_replace(',', '.', trim((string) $request->request->get('threshold')));

        if (
            $city === null
            || !\in_array($metric, AlertRule::METRICS, true)
            || !\in_array($operator, AlertRule::OPERATORS, true)
            || !is_numeric($rawThreshold)
        ) {
            $this->addFlash('error', 'alerts.error.invalid');

            return $this->redirectToRoute('app_account_alerts', status: Response::HTTP_SEE_OTHER);
        }

        // Przeliczenie z jednostek uzytkownika na bazowe (C, mm, km/h).
        $threshold = (float) $rawThreshold;
        if ($metric === AlertRule::METRIC_TEMP && $user->getTempUnit() === 'F') {
            $threshold = ($threshold - 32.0) * 5.0 / 9.0;
        } elseif ($metric === AlertRule::METRIC_WIND && $user->getWindUnit() === 'ms') {
            $threshold *= 3.6;
        }

        $validRange = match ($metric) {
            AlertRule::METRIC_TEMP => $threshold >= -60.0 && $threshold <= 60.0,
            AlertRule::METRIC_PRECIPITATION => $threshold >= 0.0 && $threshold <= 500.0,
            AlertRule::METRIC_WIND => $threshold >= 0.0 && $threshold <= 300.0,
            default => false,
        };

        if (!$validRange) {
            $this->addFlash('error', 'alerts.error.range');

            return $this->redirectToRoute('app_account_alerts', status: Response::HTTP_SEE_OTHER);
        }

        $rule = (new AlertRule($user, $city))
            ->setMetric($metric)
            ->setOperator($operator)
            ->setThreshold($threshold);

        $em->persist($rule);
        $em->flush();

        // Sprawdzamy nowa regule od razu na najblizsze 24 h.
        $triggered = $evaluator->evaluateSingle($rule);

        $this->addFlash('success', $triggered !== null ? 'alerts.flash.created_triggered' : 'alerts.flash.created');

        return $this->redirectToRoute('app_account_alerts', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id<\d+>}/toggle', name: 'app_account_alert_toggle', methods: ['POST'])]
    public function toggle(int $id, Request $request, AlertRuleRepository $rules, EntityManagerInterface $em): Response
    {
        if (!$this->isCsrfTokenValid('alert-toggle-' . $id, (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'account.error.csrf');

            return $this->redirectToRoute('app_account_alerts', status: Response::HTTP_SEE_OTHER);
        }

        $rule = $rules->find($id);
        if ($rule === null || $rule->getUser()->getId() !== $this->getUser()?->getId()) {
            throw $this->createNotFoundException();
        }

        $rule->setIsActive(!$rule->isActive());
        $em->flush();

        $this->addFlash('success', $rule->isActive() ? 'alerts.flash.enabled' : 'alerts.flash.disabled');

        return $this->redirectToRoute('app_account_alerts', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id<\d+>}/delete', name: 'app_account_alert_delete', methods: ['POST'])]
    public function delete(int $id, Request $request, AlertRuleRepository $rules, EntityManagerInterface $em): Response
    {
        if (!$this->isCsrfTokenValid('alert-delete-' . $id, (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'account.error.csrf');

            return $this->redirectToRoute('app_account_alerts', status: Response::HTTP_SEE_OTHER);
        }

        $rule = $rules->find($id);
        if ($rule === null || $rule->getUser()->getId() !== $this->getUser()?->getId()) {
            throw $this->createNotFoundException();
        }

        $em->remove($rule);
        $em->flush();

        $this->addFlash('success', 'alerts.flash.deleted');

        return $this->redirectToRoute('app_account_alerts', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/notifications/{id<\d+>}/read', name: 'app_notification_read', methods: ['POST'])]
    public function markRead(int $id, Request $request, NotificationRepository $notifications, EntityManagerInterface $em): Response
    {
        if (!$this->isCsrfTokenValid('notif-read-' . $id, (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'account.error.csrf');

            return $this->safeBack($request);
        }

        $notification = $notifications->find($id);
        if ($notification === null || $notification->getUser()->getId() !== $this->getUser()?->getId()) {
            throw $this->createNotFoundException();
        }

        $notification->setIsRead(true);
        $em->flush();

        return $this->safeBack($request);
    }

    #[Route('/notifications/read-all', name: 'app_notifications_read_all', methods: ['POST'])]
    public function markAllRead(Request $request, NotificationRepository $notifications): Response
    {
        if (!$this->isCsrfTokenValid('notif-read-all', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'account.error.csrf');

            return $this->safeBack($request);
        }

        /** @var User $user */
        $user = $this->getUser();
        $notifications->markAllReadForUser($user);

        return $this->safeBack($request);
    }

    private function safeBack(Request $request): Response
    {
        $returnTo = (string) $request->request->get('returnTo', '');
        if ($returnTo !== '' && str_starts_with($returnTo, '/') && !str_starts_with($returnTo, '//')) {
            return $this->redirect($returnTo, Response::HTTP_SEE_OTHER);
        }

        return $this->redirectToRoute('app_account_alerts', status: Response::HTTP_SEE_OTHER);
    }
}
