<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\WeatherRefresher;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:cleanup-forecasts', description: 'Usuwa prognozy starsze niż 3 dni (SRS 4.3).')]
final class CleanupForecastsCommand extends Command
{
    public function __construct(private readonly WeatherRefresher $refresher)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('days', null, InputOption::VALUE_REQUIRED, 'Ile dni wstecz zostawić', (string) WeatherRefresher::KEEP_DAYS);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $days = filter_var($input->getOption('days'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($days === false) {
            (new SymfonyStyle($input, $output))->error('Opcja --days musi być dodatnią liczbą całkowitą.');

            return Command::INVALID;
        }

        $deleted = $this->refresher->cleanup($days);
        (new SymfonyStyle($input, $output))->success(sprintf('Usunięto %d prognoz starszych niż %d dni.', $deleted, $days));

        return Command::SUCCESS;
    }
}
