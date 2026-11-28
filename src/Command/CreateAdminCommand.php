<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Pierwsze konto administratora tworzymy komendą w konsoli (WF-26).
 * Jeśli konto z tym e-mailem istnieje — dostaje rolę administratora.
 */
#[AsCommand(name: 'app:create-admin', description: 'Tworzy konto administratora (albo nadaje rolę ROLE_ADMIN istniejącemu kontu).')]
final class CreateAdminCommand extends Command
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'E-mail administratora')
            ->addArgument('name', InputArgument::OPTIONAL, 'Nazwa wyświetlana', 'Administrator');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = mb_strtolower(trim((string) $input->getArgument('email')));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $io->error('Nieprawidłowy adres e-mail.');

            return Command::INVALID;
        }

        $user = $this->users->findOneBy(['email' => $email]);
        if ($user === null) {
            $password = (string) $io->askHidden('Hasło (min. 8 znaków)', static function (?string $value): string {
                if ($value === null || mb_strlen($value) < 8) {
                    throw new \RuntimeException('Hasło musi mieć co najmniej 8 znaków.');
                }

                return $value;
            });
            $user = (new User())->setEmail($email)->setName((string) $input->getArgument('name'));
            $user->setPassword($this->hasher->hashPassword($user, $password));
            $this->em->persist($user);
        }

        $user->setRoles(array_values(array_unique([...$user->getRoles(), 'ROLE_ADMIN'])));
        $this->em->flush();

        $io->success(sprintf('Konto %s ma teraz rolę administratora.', $email));

        return Command::SUCCESS;
    }
}
