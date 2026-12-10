<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[AsController]
final class AuthController
{
    // utilisateur rechargé en base par le fournisseur du firewall, pas lu dans le payload du JWT
    #[Route('/api/me', name: 'api_me', methods: ['GET'])]
    public function me(#[CurrentUser] User $user): JsonResponse
    {
        return new JsonResponse(['email' => $user->getEmail(), 'roles' => $user->getRoles()]);
    }

    // contrôleur plutôt que le logout du firewall : celui-ci répond par une redirection, pas un 204
    #[Route('/api/logout', name: 'api_logout', methods: ['POST'])]
    public function logout(): Response
    {
        $response = new Response(status: Response::HTTP_NO_CONTENT);
        $response->headers->clearCookie('BEARER', '/', null, true, true, Cookie::SAMESITE_STRICT);

        return $response;
    }
}
