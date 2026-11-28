<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\City;
use App\Entity\Station;
use App\Enum\Country;
use App\Repository\CityRepository;
use App\Repository\StationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[AsCommand(
    name: 'app:import-locations',
    description: 'Importuje stacje pomiarowe (data/stations.json) oraz miejscowości z GeoNames (PL, CZ, GR).',
)]
final class ImportLocationsCommand extends Command
{
    private const GEONAMES_CITIES_URL = 'https://download.geonames.org/export/dump/cities15000.zip';
    private const GEONAMES_ADMIN1_URL = 'https://download.geonames.org/export/dump/admin1CodesASCII.txt';

    /**
     * Polskie i angielskie nazwy dla miast, gdzie GeoNames ma inną nazwę główną (np. Warsaw / Athens).
     * Klucz = geonamesId, wartość = [namePl, nameEn].
     *
     * @var array<int, array{0: string, 1: string}>
     */
    private const NAME_OVERRIDES = [
        // Polska
        756135 => ['Warszawa', 'Warsaw'],
        // Czechy
        3067696 => ['Praga', 'Prague'],
        3068799 => ['Ostrawa', 'Ostrava'],
        3068160 => ['Pilzno', 'Pilsen'],
        3069011 => ['Ołomuniec', 'Olomouc'],
        3077916 => ['Czeskie Budziejowice', 'Ceske Budejovice'],
        3073803 => ['Karlowe Wary', 'Karlovy Vary'],
        3063548 => ['Uście nad Łabą', 'Usti nad Labem'],
        // Grecja
        264371 => ['Ateny', 'Athens'],
        734077 => ['Saloniki', 'Thessaloniki'],
        255274 => ['Pireus', 'Piraeus'],
        255683 => ['Patras', 'Patras'],
        261745 => ['Heraklion', 'Heraklion'],
        258576 => ['Larisa', 'Larissa'],
        251833 => ['Wolos', 'Volos'],
        261779 => ['Janina', 'Ioannina'],
        260114 => ['Chania', 'Chania'],
        400666 => ['Rodos', 'Rhodes'],
        2463679 => ['Korfu', 'Corfu'],
        259289 => ['Korynt', 'Corinth'],
        256866 => ['Mitylena', 'Mytilene'],
        259973 => ['Chios', 'Chios'],
        736928 => ['Aleksandropolis', 'Alexandroupoli'],
        735861 => ['Kawala', 'Kavala'],
        261604 => ['Kalamata', 'Kalamata'],
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CityRepository $cityRepository,
        private readonly StationRepository $stationRepository,
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('stations-only', null, InputOption::VALUE_NONE, 'Importuj tylko stacje z data/stations.json')
            ->addOption('cities-only', null, InputOption::VALUE_NONE, 'Importuj tylko miasta z GeoNames')
            ->addOption('refresh', null, InputOption::VALUE_NONE, 'Nadpisz istniejące rekordy danymi ze źródła (domyślnie pomija istniejące, aby zachować edycje admina)')
            ->addOption('min-population', null, InputOption::VALUE_REQUIRED, 'Minimalna liczba mieszkańców miasta (z pliku cities15000)', '20000');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $stationsOnly = (bool) $input->getOption('stations-only');
        $citiesOnly = (bool) $input->getOption('cities-only');
        $refresh = (bool) $input->getOption('refresh');

        $rawMinPop = (string) $input->getOption('min-population');
        if (!ctype_digit($rawMinPop)) {
            $io->error('Opcja --min-population musi być nieujemną liczbą całkowitą.');

            return Command::INVALID;
        }
        $minPopulation = (int) $rawMinPop;

        if ($stationsOnly && $citiesOnly) {
            $io->error('Nie łącz opcji --stations-only i --cities-only.');

            return Command::INVALID;
        }

        if (!$citiesOnly) {
            [$created, $updated, $skipped] = $this->importStations($refresh);
            $io->success(sprintf('Stacje: %d dodanych, %d zaktualizowanych, %d pominiętych.', $created, $updated, $skipped));
        }

        if (!$stationsOnly) {
            $io->text('Pobieram dane z GeoNames (cities15000.zip + regiony)...');
            try {
                [$created, $updated, $skipped] = $this->importCities($minPopulation, $refresh);
            } catch (HttpClientExceptionInterface $e) {
                $io->error(sprintf(
                    'Nie udało się pobrać danych z GeoNames: %s (ponów komendę z opcją --cities-only).',
                    $e->getMessage(),
                ));

                return Command::FAILURE;
            }
            $io->success(sprintf(
                'Miejscowości (>= %d mieszk.): %d dodanych, %d zaktualizowanych, %d pominiętych.',
                $minPopulation,
                $created,
                $updated,
                $skipped,
            ));
        }

        return Command::SUCCESS;
    }

    /** @return array{0: int, 1: int, 2: int} */
    private function importStations(bool $refresh): array
    {
        $path = $this->projectDir.'/data/stations.json';
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new \RuntimeException(sprintf('Nie można odczytać pliku %s.', $path));
        }

        /** @var list<array{code: string, country: string, region: string, name: string, latitude: float, longitude: float}> $rows */
        $rows = json_decode($raw, true, 512, \JSON_THROW_ON_ERROR);

        $seenCodes = [];
        foreach ($rows as $row) {
            if (isset($seenCodes[$row['code']])) {
                throw new \RuntimeException(sprintf('Zduplikowany kod stacji w data/stations.json: %s.', $row['code']));
            }
            $seenCodes[$row['code']] = true;
        }

        $existingByCode = [];
        foreach ($this->stationRepository->findAll() as $station) {
            $existingByCode[$station->getCode()] = $station;
        }

        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($rows as $row) {
            $station = $existingByCode[$row['code']] ?? null;
            if ($station !== null && !$refresh) {
                ++$skipped;
                continue;
            }

            if ($station === null) {
                $station = (new Station())->setCode($row['code']);
                $this->em->persist($station);
                $existingByCode[$row['code']] = $station;
                ++$created;
            } else {
                ++$updated;
            }

            $station
                ->setCountry(Country::from($row['country']))
                ->setRegion($row['region'])
                ->setName($row['name'])
                ->setLatitude((float) $row['latitude'])
                ->setLongitude((float) $row['longitude']);
        }

        $this->em->flush();

        return [$created, $updated, $skipped];
    }

    /** @return array{0: int, 1: int, 2: int} */
    private function importCities(int $minPopulation, bool $refresh): array
    {
        $admin1 = $this->fetchAdmin1Regions();
        $tsv = $this->fetchGeoNamesCitiesTsv();

        $existingByGeoId = [];
        foreach ($this->cityRepository->findAll() as $city) {
            if ($city->getGeonamesId() !== null) {
                $existingByGeoId[$city->getGeonamesId()] = $city;
            }
        }

        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach (explode("\n", $tsv) as $line) {
            if ($line === '') {
                continue;
            }

            $cols = explode("\t", $line);
            if (\count($cols) < 15) {
                continue;
            }

            $country = Country::tryFrom($cols[8]);
            if ($country === null) {
                continue;
            }

            // Pomijamy dzielnice (PPLX), zostawiamy właściwe miejscowości.
            if ($cols[7] === 'PPLX') {
                continue;
            }

            $population = (int) $cols[14];
            if ($population < $minPopulation) {
                continue;
            }

            $geonamesId = (int) $cols[0];
            $city = $existingByGeoId[$geonamesId] ?? null;
            if ($city !== null && !$refresh) {
                ++$skipped;
                continue;
            }

            $regionKey = $country->value.'.'.$cols[10];
            $region = $admin1[$regionKey] ?? '';

            $hasOverride = isset(self::NAME_OVERRIDES[$geonamesId]);
            if ($hasOverride) {
                [$namePl, $nameEn] = self::NAME_OVERRIDES[$geonamesId];
            } else {
                $namePl = $cols[1];
                $nameEn = $cols[2] !== '' ? $cols[2] : $cols[1];
            }

            if ($city === null) {
                $city = (new City())->setGeonamesId($geonamesId);
                $this->em->persist($city);
                $existingByGeoId[$geonamesId] = $city;
                ++$created;
            } else {
                ++$updated;
            }

            $city
                ->setCountry($country)
                ->setRegion($region)
                ->setNamePl($namePl)
                ->setNameEn($nameEn)
                ->setLatitude((float) $cols[4])
                ->setLongitude((float) $cols[5])
                ->setPopulation($population);

            if ($hasOverride) {
                $terms = array_unique(array_filter(array_map(
                    City::normalizeSearchText(...),
                    [$namePl, $nameEn, $cols[1], $cols[2]],
                )));
                $city->setSearchName(implode(' ', $terms));
            }
        }

        $this->em->flush();

        return [$created, $updated, $skipped];
    }

    /** @return array<string, string> */
    private function fetchAdmin1Regions(): array
    {
        $content = $this->httpClient->request('GET', self::GEONAMES_ADMIN1_URL, ['timeout' => 30])->getContent();
        $regions = [];

        foreach (explode("\n", $content) as $line) {
            if ($line === '') {
                continue;
            }
            $cols = explode("\t", $line);
            if (\count($cols) < 2) {
                continue;
            }
            $prefix = substr($cols[0], 0, 2);
            if (Country::tryFrom($prefix) !== null) {
                $regions[$cols[0]] = $cols[1];
            }
        }

        return $regions;
    }

    private function fetchGeoNamesCitiesTsv(): string
    {
        $zipContent = $this->httpClient->request('GET', self::GEONAMES_CITIES_URL, ['timeout' => 60])->getContent();

        $tmpFile = tempnam(sys_get_temp_dir(), 'geonames_');
        if ($tmpFile === false) {
            throw new \RuntimeException('Nie udało się utworzyć pliku tymczasowego.');
        }

        try {
            $written = file_put_contents($tmpFile, $zipContent);
            if ($written === false || $written !== \strlen($zipContent)) {
                throw new \RuntimeException('Nie udało się zapisać pobranego archiwum GeoNames.');
            }
            $zip = new \ZipArchive();
            if ($zip->open($tmpFile) !== true) {
                throw new \RuntimeException('Nie udało się rozpakować cities15000.zip z GeoNames.');
            }

            $tsv = $zip->getFromName('cities15000.txt');
            $zip->close();

            if ($tsv === false) {
                throw new \RuntimeException('Brak pliku cities15000.txt w archiwum GeoNames.');
            }

            return $tsv;
        } finally {
            if (is_file($tmpFile)) {
                unlink($tmpFile);
            }
        }
    }
}
