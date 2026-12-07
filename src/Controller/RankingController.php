<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\Country;
use App\Service\RankingService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Ranking miejscowości (SRS 3.6) — ładowany do okienka na mapie (<turbo-frame id="city-panel">).
 */
final class RankingController extends AbstractController
{
    #[Route('/{_locale}/ranking', name: 'app_ranking_panel', requirements: ['_locale' => 'pl|en'], methods: ['GET'])]
    public function panel(Request $request, RankingService $ranking): Response
    {
        $metric = \in_array($m = $request->query->get('metric'), RankingService::METRICS, true) ? $m : 'warm';
        $country = Country::tryFrom((string) $request->query->get('country')) ?? Country::PL;
        $day = min(max($request->query->getInt('day'), 0), RankingService::DAYS - 1);

        $today = new \DateTimeImmutable('today', new \DateTimeZone($country->timezone()));

        return $this->render('ranking/_panel.html.twig', [
            'metric' => $metric,
            'country' => $country,
            'day' => $day,
            'days' => array_map(static fn (int $i) => $today->modify("+{$i} days"), range(0, RankingService::DAYS - 1)),
            // Najpierw ekran wyboru; lista dopiero po „Pokaż ranking”.
            'rows' => $request->query->has('show') ? $ranking->top($metric, $country, $day) : null,
        ]);
    }
}
