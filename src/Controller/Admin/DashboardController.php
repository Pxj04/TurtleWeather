<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Repository\AuditLogRepository;
use App\Repository\CityRepository;
use App\Repository\ForecastRepository;
use App\Repository\StationRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Strona startowa panelu administratora (SRS 3.10) — krótkie podsumowanie danych i ostatnie zmiany.
 * Dostęp: tylko ROLE_ADMIN (WNF-07) — sprawdzane w security.yaml i dodatkowo tutaj.
 */
#[Route('/{_locale}/admin', requirements: ['_locale' => 'pl|en'])]
#[IsGranted('ROLE_ADMIN')]
final class DashboardController extends AbstractController
{
    #[Route('', name: 'admin_dashboard', methods: ['GET'])]
    public function index(
        UserRepository $users,
        StationRepository $stations,
        CityRepository $cities,
        ForecastRepository $forecasts,
        AuditLogRepository $log,
    ): Response {
        return $this->render('admin/dashboard.html.twig', [
            'userStats' => $users->stats(),
            'stationsActive' => $stations->count(['active' => true]),
            'stationsTotal' => $stations->count([]),
            'cities' => $cities->count([]),
            'forecasts' => $forecasts->count([]),
            'recent' => $log->findBy([], ['createdAt' => 'DESC', 'id' => 'DESC'], 6),
        ]);
    }
}
