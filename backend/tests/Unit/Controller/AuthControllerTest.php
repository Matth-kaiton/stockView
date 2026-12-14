<?php

declare(strict_types=1);

namespace App\Tests\Unit\Controller;

use App\Controller\AuthController;
use App\Entity\User;
use Lexik\Bundle\JWTAuthenticationBundle\Exception\JWTDecodeFailureException;
use Lexik\Bundle\JWTAuthenticationBundle\Exception\MissingClaimException;
use Lexik\Bundle\JWTAuthenticationBundle\Services\BlockedTokenManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\TokenExtractor\TokenExtractorInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class AuthControllerTest extends TestCase
{
    public function testMeReturnsEmailAndRolesOnly(): void
    {
        $user = (new User())->setEmail('admin@test.fr')->setRoles(['ROLE_ADMIN'])->setPassword('hash');

        $controller = new AuthController(
            self::createStub(TokenExtractorInterface::class),
            self::createStub(JWTTokenManagerInterface::class),
            self::createStub(BlockedTokenManagerInterface::class),
        );
        $response = $controller->me($user);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['email' => 'admin@test.fr', 'roles' => ['ROLE_ADMIN', 'ROLE_USER']], json_decode((string) $response->getContent(), true));
    }

    public function testLogoutBlocksTheValidTokenAndExpiresTheCookie(): void
    {
        $request = new Request();
        $payload = ['jti' => 'abc123', 'exp' => 4102444800, 'username' => 'admin@test.fr'];

        $extractor = $this->createMock(TokenExtractorInterface::class);
        $extractor->expects(self::once())->method('extract')->with($request)->willReturn('le.jwt.signe');
        $jwtManager = $this->createMock(JWTTokenManagerInterface::class);
        $jwtManager->expects(self::once())->method('parse')->with('le.jwt.signe')->willReturn($payload);
        $blockedTokens = $this->createMock(BlockedTokenManagerInterface::class);
        $blockedTokens->expects(self::once())->method('add')->with($payload)->willReturn(true);

        $response = (new AuthController($extractor, $jwtManager, $blockedTokens))->logout($request);

        self::assertCookieCleared($response);
    }

    public function testLogoutWithoutTokenOnlyExpiresTheCookie(): void
    {
        $extractor = self::createStub(TokenExtractorInterface::class);
        $extractor->method('extract')->willReturn(false);
        $jwtManager = $this->createMock(JWTTokenManagerInterface::class);
        $jwtManager->expects(self::never())->method('parse');
        $blockedTokens = $this->createMock(BlockedTokenManagerInterface::class);
        $blockedTokens->expects(self::never())->method('add');

        $response = (new AuthController($extractor, $jwtManager, $blockedTokens))->logout(new Request());

        self::assertCookieCleared($response);
    }

    public function testLogoutWithInvalidOrExpiredTokenBlocksNothingAndStillAnswers204(): void
    {
        $extractor = self::createStub(TokenExtractorInterface::class);
        $extractor->method('extract')->willReturn('jwt.expire.ou.falsifie');
        $jwtManager = $this->createMock(JWTTokenManagerInterface::class);
        $jwtManager->expects(self::once())->method('parse')->with('jwt.expire.ou.falsifie')
            ->willThrowException(new JWTDecodeFailureException(JWTDecodeFailureException::EXPIRED_TOKEN, 'Expired JWT Token'));
        $blockedTokens = $this->createMock(BlockedTokenManagerInterface::class);
        $blockedTokens->expects(self::never())->method('add');

        $response = (new AuthController($extractor, $jwtManager, $blockedTokens))->logout(new Request());

        self::assertCookieCleared($response);
    }

    // token émis avant l'activation de la blocklist : pas de claim jti, rien à bloquer
    public function testLogoutWithTokenWithoutJtiStillAnswers204(): void
    {
        $payload = ['exp' => 4102444800, 'username' => 'admin@test.fr'];

        $extractor = self::createStub(TokenExtractorInterface::class);
        $extractor->method('extract')->willReturn('jwt.sans.jti');
        $jwtManager = self::createStub(JWTTokenManagerInterface::class);
        $jwtManager->method('parse')->willReturn($payload);
        $blockedTokens = $this->createMock(BlockedTokenManagerInterface::class);
        $blockedTokens->expects(self::once())->method('add')->with($payload)
            ->willThrowException(new MissingClaimException('jti'));

        $response = (new AuthController($extractor, $jwtManager, $blockedTokens))->logout(new Request());

        self::assertCookieCleared($response);
    }

    private static function assertCookieCleared(Response $response): void
    {
        self::assertSame(204, $response->getStatusCode());
        $cookies = $response->headers->getCookies();
        self::assertCount(1, $cookies);
        [$cookie] = $cookies;
        self::assertSame('BEARER', $cookie->getName());
        self::assertTrue($cookie->isCleared());
        self::assertTrue($cookie->isSecure());
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame(Cookie::SAMESITE_STRICT, $cookie->getSameSite());
        self::assertSame('/', $cookie->getPath());
    }
}
