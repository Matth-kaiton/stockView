<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    public function testGetRolesReturnsListWithoutDuplicates(): void
    {
        $user = (new User())->setRoles(['ROLE_USER', 'ROLE_USER', 'ROLE_ADMIN']);

        // === also checks keys 0 and 1: a non-list array becomes a JSON object in the JWT claim
        self::assertSame(['ROLE_USER', 'ROLE_ADMIN'], $user->getRoles());
    }

    public function testGetRolesAlwaysContainsRoleUser(): void
    {
        $user = (new User())->setRoles([]);

        self::assertSame(['ROLE_USER'], $user->getRoles());
    }
}
