<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\City;
use App\Entity\User;
use App\Entity\WeatherWarning;
use App\Enum\Country;
use App\Repository\CityRepository;
use App\Service\TurtleTips;
use App\Service\WeatherInterpolator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Wyszukiwarka miejscowości (SRS 3.1) i okienko z pogodą miejscowości (SRS 3.2).
 */
#[Route('/{_locale}', requirements: ['_locale' => 'pl|en'])]
final class CityController extends AbstractController
{
    private const MIN_QUERY_LENGTH = 2;

    /**
     * Podpowiedzi po wpisaniu min. 2 liter (WF-02, WF-03).
     */
    #[Route('/search/suggest', name: 'app_search_suggest', methods: ['GET'])]
    public function suggest(Request $request, CityRepository $cities): JsonResponse
    {
        $query = trim((string) $request->query->get('q', ''));
        if (mb_strlen($query) < self::MIN_QUERY_LENGTH) {
            return $this->json([]);
        }

        $locale = $request->getLocale();

        return $this->json(array_map(static fn (City $c): array => [
            'id' => $c->getId(),
            'name' => $c->getName($locale),
            'region' => $c->getRegion(),
            'country' => $c->getCountry()->value,
            'countryLabel' => $c->getCountry()->label($locale),
            'lat' => $c->getLatitude(),
            'lng' => $c->getLongitude(),
        ], $cities->search($query, 8)));
    }

    /**
     * Wysłanie formularza wyszukiwarki (Enter / bez JS): pierwsza pasująca miejscowość albo komunikat (WF-04).
     */
    #[Route('/search', name: 'app_search', methods: ['GET'])]
    public function search(Request $request, CityRepository $cities): Response
    {
        $query = trim((string) $request->query->get('q', ''));
        $found = mb_strlen($query) >= self::MIN_QUERY_LENGTH ? $cities->search($query, 1) : [];

        if ($found === []) {
            $this->addFlash('error', 'search.not_found');

            return $this->redirectToRoute('app_home');
        }

        return $this->redirectToRoute('app_home', ['city' => $found[0]->getId()]);
    }

    /**
     * Zawartość okienka z pogodą (ładowana do <turbo-frame id="city-panel">).
     */
    #[Route('/city/{id<\d+>}/panel', name: 'app_city_panel', methods: ['GET'])]
    public function panel(int $id, CityRepository $cities, WeatherInterpolator $interpolator, EntityManagerInterface $em): Response
    {
        $city = $cities->find($id) ?? throw new NotFoundHttpException();

        $nearest = $interpolator->nearestStations($city->getLatitude(), $city->getLongitude());
        $steps = $interpolator->forecastFor($nearest);
        $timezone = $city->getCountry()->timezone();

        $sources = [];
        foreach ($steps as $s) {
            foreach ($s['sources'] as $src) {
                $sources[$src] = true;
            }
        }

        /** @var list<WeatherWarning> $warnings */
        $warnings = $em->createQueryBuilder()
            ->select('w')
            ->from(WeatherWarning::class, 'w')
            ->andWhere('w.country = :country')
            ->andWhere('w.region IS NULL OR w.region = :region')
            ->andWhere('w.startsAt <= :now AND w.endsAt >= :now')
            ->setParameter('country', $city->getCountry())
            ->setParameter('region', $city->getRegion())
            ->setParameter('now', new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->orderBy('w.level', 'DESC')
            ->getQuery()
            ->getResult();

        $night = self::isNight($city);
        $current = $steps[0] ?? null;
        $user = $this->getUser();

        return $this->render('city/_panel.html.twig', [
            'city' => $city,
            'isFavorite' => $user instanceof User && $user->getFavoriteCities()->contains($city),
            'scene' => self::sceneFor($city),
            'night' => $night,
            'tip' => $current ? TurtleTips::for($current['condition'], $current['temperature'], $current['windSpeed'], $current['precipitation'], $night) : null,
            'nearest' => $nearest,
            'current' => $steps[0] ?? null,
            'steps' => $steps,
            'days' => $interpolator->daily($steps, $timezone),
            'timezone' => $timezone,
            'sources' => array_keys($sources),
            'warnings' => $warnings,
        ]);
    }

    /**
     * Rodzaj krajobrazu w tle okienka. Proste reguły — nie mamy wysokości n.p.m. w bazie.
     */
    private static function sceneFor(City $city): string
    {
        $lat = $city->getLatitude();

        return match (true) {
            $city->getCountry() === Country::GR => 'greece',
            $city->getCountry() === Country::PL && $lat >= 54.0 => 'coast',          // wybrzeże Bałtyku
            $city->getCountry() === Country::PL && $lat < 49.75 => 'mountains',      // Podhale, Beskidy, Bieszczady
            $city->getCountry() === Country::CZ && in_array($city->getRegion(), ['Liberec', 'Karlovy Vary', 'Hradec Kralove', 'Hradec Králové'], true) => 'mountains',
            default => 'plains',
        };
    }

    /** Noc = przed wschodem lub po zachodzie słońca w tej miejscowości. */
    private static function isNight(City $city): bool
    {
        $now = time();
        $sun = date_sun_info($now, $city->getLatitude(), $city->getLongitude());
        if (!is_int($sun['sunrise']) || !is_int($sun['sunset'])) {
            return false;
        }

        return $now < $sun['sunrise'] || $now > $sun['sunset'];
    }
}
