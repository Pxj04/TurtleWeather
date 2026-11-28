<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\StationRepository;
use App\Service\OpenWeatherImportService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:import-forecasts',
    description: 'Pobiera prognozy 5-dniowe (co 3h) z OpenWeatherMap dla aktywnych stacji.',
)]
final class ImportForecastsCommand extends Command
{
    public function __construct(
        private readonly OpenWeatherImportService $importService,
        private readonly StationRepository $stationRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('station', null, InputOption::VALUE_REQUIRED, 'Kod pojedynczej aktywnej stacji do zaimportowania (np. PL-WAW)')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Maksymalna liczba aktywnych stacji do pobrania');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!$this->importService->hasApiKey()) {
            $io->error('Brak klucza OWM_API_KEY. Dodaj go w pliku .env.local (wzór w .env.local.example).');

            return Command::FAILURE;
        }

        $stationCode = $input->getOption('station');
        $rawLimit = $input->getOption('limit');

        if ($stationCode !== null && $rawLimit !== null) {
            $io->error('Nie łącz opcji --station i --limit.');

            return Command::INVALID;
        }

        if ($stationCode !== null) {
            $station = $this->stationRepository->findOneBy(['code' => strtoupper(trim((string) $stationCode))]);
            if ($station === null) {
                $io->error(sprintf('Nie znaleziono stacji o kodzie "%s".', $stationCode));

                return Command::INVALID;
            }
            if (!$station->isActive()) {
                $io->error(sprintf('Stacja "%s" jest nieaktywna.', $station->getCode()));

                return Command::INVALID;
            }
            $stations = [$station];
        } else {
            $limit = null;
            if ($rawLimit !== null) {
                $validated = filter_var((string) $rawLimit, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($validated === false) {
                    $io->error('Opcja --limit musi być dodatnią liczbą całkowitą.');

                    return Command::INVALID;
                }
                $limit = $validated;
            }

            $stations = $this->stationRepository->findAllActive();
            if ($limit !== null) {
                $stations = \array_slice($stations, 0, $limit);
            }
        }

        if ($stations === []) {
            $io->warning('Brak aktywnych stacji w bazie. Uruchom najpierw: php bin/console app:import-locations');

            return Command::SUCCESS;
        }

        $io->text(sprintf('Pobieram prognozy z OpenWeatherMap dla %d stacji...', \count($stations)));
        $summary = $this->importService->importAll($stations);

        foreach ($summary['errors'] as $error) {
            $io->warning($error);
        }

        $message = sprintf(
            'Stacje: %d OK, %d błędów. Prognozy: %d dodanych, %d zaktualizowanych, %d pominiętych (zablokowanych).',
            $summary['stationsOk'],
            $summary['stationsFailed'],
            $summary['created'],
            $summary['updated'],
            $summary['skippedLocked'],
        );

        if ($summary['stationsFailed'] > 0) {
            $io->error($message);

            return Command::FAILURE;
        }

        $io->success($message);

        return Command::SUCCESS;
    }
}
