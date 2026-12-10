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
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

// seul moyen de créer un compte en prod (pas de fixtures) : le mot de passe ne passe jamais en argument (historique shell, ps)
#[AsCommand(name: 'app:create-admin', description: 'Crée un compte administrateur (ROLE_ADMIN)')]
final class CreateAdminCommand extends Command
{
    private const MIN_PASSWORD_LENGTH = 12;

    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly ValidatorInterface $validator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED)
            ->addOption('password-stdin', null, InputOption::VALUE_NONE, 'Lit le mot de passe sur l\'entrée standard (automatisation)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        // même forme que celle saisie au login : pas de doublon selon la casse
        $email = mb_strtolower(trim((string) $input->getArgument('email')));

        if (null !== $this->users->findOneBy(['email' => $email])) {
            $io->error(sprintf('Un compte existe déjà pour %s.', $email));

            return Command::FAILURE;
        }

        if ($input->getOption('password-stdin')) {
            $stream = ($input instanceof StreamableInputInterface ? $input->getStream() : null) ?? STDIN;
            $password = trim((string) stream_get_contents($stream));
        } else {
            $password = trim((string) $io->askHidden('Mot de passe'));
        }

        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            $io->error(sprintf('Mot de passe trop court : %d caractères minimum.', self::MIN_PASSWORD_LENGTH));

            return Command::FAILURE;
        }

        $user = (new User())->setEmail($email)->setRoles(['ROLE_ADMIN']);
        $user->setPassword($this->hasher->hashPassword($user, $password));

        $violations = $this->validator->validate($user);
        if (\count($violations) > 0) {
            $io->error((string) $violations);

            return Command::FAILURE;
        }

        $this->em->persist($user);
        $this->em->flush();
        $io->success(sprintf('Administrateur %s créé.', $email));

        return Command::SUCCESS;
    }
}
