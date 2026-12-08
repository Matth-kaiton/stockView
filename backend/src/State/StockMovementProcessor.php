<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\StockMovement;
use App\Entity\User;
use App\Enum\MovementType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/** @implements ProcessorInterface<StockMovement, StockMovement> */
final class StockMovementProcessor implements ProcessorInterface
{
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private ProcessorInterface $persistProcessor,
        private TokenStorageInterface $tokenStorage,
        private AuthorizationCheckerInterface $authorizationChecker,
    ) {
    }

    /** @param StockMovement $data */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): StockMovement
    {
        if (MovementType::ADJUSTMENT === $data->getType() && !$this->authorizationChecker->isGranted('ROLE_ADMIN')) {
            throw new AccessDeniedException('Seul un administrateur peut faire un ajustement.');
        }

        $user = $this->tokenStorage->getToken()?->getUser();
        if (!$user instanceof User) {
            throw new \LogicException('Aucun utilisateur authentifié.');
        }

        $data->setUser($user);
        // shortcut: pas de verrou pessimiste, deux sorties concurrentes peuvent passer le contrôle ; ajouter un SELECT ... FOR UPDATE si usage multi-utilisateur réel.
        $data->setDelta($data->getProduct()->applyMovement($data->getType(), $data->getQuantity()));

        return $this->persistProcessor->process($data, $operation, $uriVariables, $context);
    }
}
