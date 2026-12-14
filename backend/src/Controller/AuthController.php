<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use Lexik\Bundle\JWTAuthenticationBundle\Exception\JWTFailureException;
use Lexik\Bundle\JWTAuthenticationBundle\Services\BlockedTokenManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\TokenExtractor\TokenExtractorInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[AsController]
final class AuthController
{
    public function __construct(
        private TokenExtractorInterface $tokenExtractor,
        private JWTTokenManagerInterface $jwtManager,
        private BlockedTokenManagerInterface $blockedTokens,
    ) {
    }

    // utilisateur rechargé en base par le fournisseur du firewall, pas lu dans le payload du JWT
    #[Route('/api/me', name: 'api_me', methods: ['GET'])]
    public function me(#[CurrentUser] User $user): JsonResponse
    {
        return new JsonResponse(['email' => $user->getEmail(), 'roles' => $user->getRoles()]);
    }

    // contrôleur plutôt que le logout du firewall : celui-ci répond par une redirection, pas un 204
    #[Route('/api/logout', name: 'api_logout', methods: ['POST'])]
    public function logout(Request $request): Response
    {
        $token = $this->tokenExtractor->extract($request);
        if (false !== $token) {
            try {
                $this->blockedTokens->add($this->jwtManager->parse($token));
            } catch (JWTFailureException) {
                // token invalide, expiré ou sans jti : rien à révoquer, on efface quand même le cookie
            }
        }

        $response = new Response(status: Response::HTTP_NO_CONTENT);
        $response->headers->clearCookie('BEARER', '/', null, true, true, Cookie::SAMESITE_STRICT);

        return $response;
    }
}
