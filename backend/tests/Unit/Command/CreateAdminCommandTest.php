<?php

declare(strict_types=1);

namespace App\Tests\Unit\Command;

use App\Command\CreateAdminCommand;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class CreateAdminCommandTest extends TestCase
{
    public function testCreatesAdminWithHashedPasswordReadFromStdin(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('persist')->with(self::callback(
            static fn (User $u): bool => 'admin@prod.test' === $u->getEmail()
                && ['ROLE_ADMIN', 'ROLE_USER'] === $u->getRoles()
                && 'hash(correct-horse-battery)' === $u->getPassword(),
        ));
        $em->expects(self::once())->method('flush');

        $tester = $this->tester(existing: null, em: $em);
        $tester->setInputs(["correct-horse-battery\n"]);
        $status = $tester->execute(['email' => 'admin@prod.test', '--password-stdin' => true]);

        self::assertSame(Command::SUCCESS, $status);
    }

    public function testAsksPasswordInteractively(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('persist')->with(self::callback(static fn (User $u): bool => 'hash(correct-horse-battery)' === $u->getPassword()));

        $tester = $this->tester(existing: null, em: $em);
        $tester->setInputs(['correct-horse-battery']);

        self::assertSame(Command::SUCCESS, $tester->execute(['email' => 'admin@prod.test']));
    }

    public function testRefusesExistingEmail(): void
    {
        $tester = $this->tester(existing: new User(), em: $this->neverPersists());
        $tester->setInputs(["correct-horse-battery\n"]);

        self::assertSame(Command::FAILURE, $tester->execute(['email' => 'admin@prod.test', '--password-stdin' => true]));
        self::assertStringContainsString('existe déjà', $tester->getDisplay());
    }

    public function testRefusesEmptyPassword(): void
    {
        $tester = $this->tester(existing: null, em: $this->neverPersists());
        $tester->setInputs(["\n"]);

        self::assertSame(Command::FAILURE, $tester->execute(['email' => 'admin@prod.test', '--password-stdin' => true]));
        self::assertStringContainsString('12 caractères minimum', $tester->getDisplay());
    }

    public function testRefusesPasswordShorterThan12CharactersAfterTrim(): void
    {
        $tester = $this->tester(existing: null, em: $this->neverPersists());
        $tester->setInputs(["  elevenchars  \n"]);

        self::assertSame(Command::FAILURE, $tester->execute(['email' => 'admin@prod.test', '--password-stdin' => true]));
        self::assertStringContainsString('Mot de passe trop court', $tester->getDisplay());
    }

    public function testNormalizesEmail(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('persist')->with(self::callback(static fn (User $u): bool => 'admin@prod.test' === $u->getEmail()));

        $tester = $this->tester(existing: null, em: $em);
        $tester->setInputs(["correct-horse-battery\n"]);

        self::assertSame(Command::SUCCESS, $tester->execute(['email' => '  Admin@Prod.TEST ', '--password-stdin' => true]));
    }

    public function testRefusesExistingEmailWithDifferentCase(): void
    {
        $users = $this->createMock(UserRepository::class);
        $users->expects(self::once())->method('findOneBy')->with(['email' => 'admin@prod.test'])->willReturn(new User());
        $tester = $this->tester(existing: null, em: $this->neverPersists(), users: $users);
        $tester->setInputs(["correct-horse-battery\n"]);

        self::assertSame(Command::FAILURE, $tester->execute(['email' => 'ADMIN@prod.test', '--password-stdin' => true]));
        self::assertStringContainsString('existe déjà', $tester->getDisplay());
    }

    public function testRefusesInvalidUser(): void
    {
        $violations = new ConstraintViolationList([new ConstraintViolation('This value is not a valid email address.', null, [], null, 'email', 'pas-un-email')]);
        $tester = $this->tester(existing: null, em: $this->neverPersists(), violations: $violations);
        $tester->setInputs(["correct-horse-battery\n"]);

        self::assertSame(Command::FAILURE, $tester->execute(['email' => 'pas-un-email', '--password-stdin' => true]));
        self::assertStringContainsString('not a valid email', $tester->getDisplay());
    }

    private function tester(?User $existing, EntityManagerInterface $em, ?ConstraintViolationList $violations = null, ?UserRepository $users = null): CommandTester
    {
        if (null === $users) {
            $users = $this->createStub(UserRepository::class);
            $users->method('findOneBy')->willReturn($existing);
        }
        $hasher = $this->createStub(UserPasswordHasherInterface::class);
        $hasher->method('hashPassword')->willReturnCallback(static fn (User $u, string $p): string => "hash($p)");
        $validator = $this->createStub(ValidatorInterface::class);
        $validator->method('validate')->willReturn($violations ?? new ConstraintViolationList());

        return new CommandTester(new CreateAdminCommand($users, $em, $hasher, $validator));
    }

    private function neverPersists(): EntityManagerInterface
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('persist');

        return $em;
    }
}
