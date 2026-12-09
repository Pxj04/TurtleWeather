<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\WeatherRefresher;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Odświeżenie danych pogodowych: import z OpenWeatherMap → generator dla braków → czyszczenie starych prognoz.
 * Z opcją --loop działa jako harmonogram i powtarza to co 3 godziny (WF-40) — uruchamia go serwis „scheduler” w compose.yaml.
 */
#[AsCommand(name: 'app:refresh-weather', description: 'Import prognoz z OWM, generator dla braków i czyszczenie (z --loop: co 3 godziny).')]
final class RefreshWeatherCommand extends Command
{
    private const INTERVAL_HOURS = 3;
    private const OFFSET_MINUTES = 5; // OWM publikuje nowe dane kilka minut po pełnej godzinie

    public function __construct(
        private readonly WeatherRefresher $refresher,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('loop', null, InputOption::VALUE_NONE, 'Działaj bez końca i odświeżaj co 3 godziny (00:05, 03:05, … UTC)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        do {
            $this->runOnce($io);

            if (!$input->getOption('loop')) {
                break;
            }

            $next = $this->nextRun();
            $io->text(sprintf('Następne odświeżenie: %s UTC', $next->format('Y-m-d H:i')));
            $this->em->clear(); // długo działający proces — nie trzymamy encji w pamięci
            sleep(max(60, $next->getTimestamp() - time()));
        } while (true);

        return Command::SUCCESS;
    }

    private function runOnce(SymfonyStyle $io): void
    {
        $io->section(sprintf('Odświeżanie pogody — %s UTC', gmdate('Y-m-d H:i')));

        try {
            $r = $this->refresher->refresh();
        } catch (\Throwable $e) {
            // W trybie harmonogramu błąd jednego cyklu nie może zatrzymać kolejnych.
            $io->error('Błąd odświeżania: '.$e->getMessage());

            return;
        }

        if ($r['import'] === null) {
            $io->warning('Brak klucza OWM_API_KEY — prognozy uzupełnia generator losowej pogody.');
        } else {
            $i = $r['import'];
            $io->text(sprintf('OpenWeatherMap: %d stacji OK, %d błędów, %d nowych, %d zaktualizowanych, %d zablokowanych pominiętych.', $i['stationsOk'], $i['stationsFailed'], $i['created'], $i['updated'], $i['skippedLocked']));
            foreach ($i['errors'] as $error) {
                $io->text('  ! '.$error);
            }
        }

        $g = $r['generated'];
        $io->text(sprintf('Generator: %d stacji, %d nowych prognoz.', $g['stations'], $g['created']));
        $io->text(sprintf('Czyszczenie: usunięto %d prognoz starszych niż %d dni.', $r['deleted'], WeatherRefresher::KEEP_DAYS));
        $a = $r['alerts'];
        $io->text(sprintf('Alerty: sprawdzono %d reguł, utworzono %d powiadomień, usunięto %d starych.', $a['checked'], $a['triggered'], $a['cleaned']));
    }

    private function nextRun(): \DateTimeImmutable
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $slot = $now->setTime((int) (floor((int) $now->format('G') / self::INTERVAL_HOURS) * self::INTERVAL_HOURS), self::OFFSET_MINUTES);

        while ($slot <= $now) {
            $slot = $slot->modify(sprintf('+%d hours', self::INTERVAL_HOURS));
        }

        return $slot;
    }
}
