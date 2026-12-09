<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\AlertEvaluator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:check-alerts', description: 'Sprawdza aktywne alerty pogodowe i usuwa powiadomienia starsze niz 30 dni.')]
final class CheckAlertsCommand extends Command
{
    public function __construct(private readonly AlertEvaluator $evaluator)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $r = $this->evaluator->evaluateAll();

        $io->success(sprintf(
            'Alerty: sprawdzono %d reguł, utworzono %d powiadomień, usunięto %d starych powiadomień (> %d dni).',
            $r['checked'],
            $r['triggered'],
            $r['cleaned'],
            AlertEvaluator::RETENTION_DAYS,
        ));

        return Command::SUCCESS;
    }
}
