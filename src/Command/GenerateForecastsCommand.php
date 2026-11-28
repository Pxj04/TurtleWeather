<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\StationRepository;
use App\Service\WeatherGenerator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:generate-forecasts',
    description: 'Generator losowej pogody: uzupełnia brakujące prognozy (co 3 h, 5 dni) dla aktywnych stacji.',
)]
final class GenerateForecastsCommand extends Command
{
    public function __construct(
        private readonly WeatherGenerator $generator,
        private readonly StationRepository $stations,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('station', null, InputOption::VALUE_REQUIRED, 'Kod jednej stacji (np. PL-WAW)')
            ->addOption('replace', null, InputOption::VALUE_NONE, 'Wygeneruj na nowo także wcześniej wygenerowane prognozy (dane z API i ręczne zostają)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $stations = null;

        if (($code = $input->getOption('station')) !== null) {
            $station = $this->stations->findOneBy(['code' => strtoupper(trim((string) $code))]);
            if ($station === null) {
                $io->error(sprintf('Nie znaleziono stacji "%s".', $code));

                return Command::INVALID;
            }
            $stations = [$station];
        }

        $s = $this->generator->fillMissing($stations, (bool) $input->getOption('replace'));
        $io->success(sprintf('Generator: %d stacji, %d nowych prognoz, %d wygenerowanych na nowo. Dane z API i ręczne nie zostały zmienione.', $s['stations'], $s['created'], $s['replaced']));

        return Command::SUCCESS;
    }
}
