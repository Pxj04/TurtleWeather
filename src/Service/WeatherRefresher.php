<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Forecast;
use App\Repository\StationRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Jeden „cykl odświeżania” danych pogodowych, uruchamiany co 3 godziny (WF-40):
 *  1. import prognoz z OpenWeatherMap dla aktywnych stacji,
 *  2. jeśli dla którejś stacji import się nie udał (albo nie ma klucza API) — brakujące prognozy
 *     uzupełnia generator losowej pogody (WF-43),
 *  3. usunięcie prognoz starszych niż 3 dni (SRS 4.3).
 */
final class WeatherRefresher
{
    public const KEEP_DAYS = 3;

    public function __construct(
        private readonly OpenWeatherImportService $import,
        private readonly WeatherGenerator $generator,
        private readonly StationRepository $stations,
        private readonly EntityManagerInterface $em,
        private readonly AlertEvaluator $alerts,
    ) {
    }

    /**
     * @return array{import: ?array{stationsOk: int, stationsFailed: int, created: int, updated: int, skippedLocked: int, errors: list<string>}, generated: array{stations: int, created: int, replaced: int}, deleted: int, alerts: array{checked: int, triggered: int, cleaned: int}}
     */
    public function refresh(): array
    {
        $stations = $this->stations->findAllActive();
        $importSummary = null;
        $failed = $stations;

        if ($this->import->hasApiKey()) {
            $importSummary = $this->import->importAll($stations);
            // Stacje, które mają po imporcie komplet danych, generator i tak pominie (uzupełnia tylko braki).
            $failed = $importSummary['stationsFailed'] > 0 ? $stations : [];
        }

        $generated = $failed !== []
            ? $this->generator->fillMissing($failed)
            : ['stations' => 0, 'created' => 0, 'replaced' => 0];

        $deleted = $this->cleanup();
        $alerts = $this->alerts->evaluateAll();

        return [
            'import' => $importSummary,
            'generated' => $generated,
            'deleted' => $deleted,
            'alerts' => $alerts,
        ];
    }

    /** Usuwa prognozy starsze niż KEEP_DAYS dni (SRS 4.3). Zwraca liczbę usuniętych wierszy. */
    public function cleanup(int $days = self::KEEP_DAYS): int
    {
        $limit = new \DateTimeImmutable(sprintf('-%d days', $days), new \DateTimeZone('UTC'));

        return (int) $this->em->createQueryBuilder()
            ->delete(Forecast::class, 'f')
            ->where('f.forecastAt < :limit')
            ->setParameter('limit', $limit)
            ->getQuery()
            ->execute();
    }
}
