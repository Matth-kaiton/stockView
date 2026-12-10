<?php

declare(strict_types=1);

namespace App\Tests\Unit\Controller;

use App\Controller\AuthController;
use App\Entity\User;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Cookie;

final class AuthControllerTest extends TestCase
{
    public function testMeReturnsEmailAndRolesOnly(): void
    {
        $user = (new User())->setEmail('admin@test.fr')->setRoles(['ROLE_ADMIN'])->setPassword('hash');

        $response = (new AuthController())->me($user);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['email' => 'admin@test.fr', 'roles' => ['ROLE_ADMIN', 'ROLE_USER']], json_decode((string) $response->getContent(), true));
    }

    public function testLogoutExpiresTheJwtCookie(): void
    {
        $response = (new AuthController())->logout();

        self::assertSame(204, $response->getStatusCode());
        [$cookie] = $response->headers->getCookies();
        self::assertSame('BEARER', $cookie->getName());
        self::assertTrue($cookie->isCleared());
        self::assertTrue($cookie->isSecure());
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame(Cookie::SAMESITE_STRICT, $cookie->getSameSite());
        self::assertSame('/', $cookie->getPath());
    }
}
