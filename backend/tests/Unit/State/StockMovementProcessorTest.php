<?php

declare(strict_types=1);

namespace App\Tests\Unit\State;

use ApiPlatform\Metadata\Post;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Product;
use App\Entity\StockMovement;
use App\Entity\User;
use App\Enum\MovementType;
use App\Exception\InsufficientStockException;
use App\State\StockMovementProcessor;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class StockMovementProcessorTest extends TestCase
{
    private User $user;
    private TokenStorage $tokenStorage;
    private Post $operation;

    protected function setUp(): void
    {
        $this->user = (new User())->setEmail('user@test.fr');
        $this->tokenStorage = new TokenStorage();
        $this->tokenStorage->setToken(new UsernamePasswordToken($this->user, 'api', $this->user->getRoles()));
        $this->operation = new Post();
    }

    public function testProcessorSetsCurrentUser(): void
    {
        $movement = $this->movement(MovementType::IN, 5);

        $this->processor($this->persistStub(), admin: false)->process($movement, $this->operation);

        self::assertSame($this->user, $movement->getUser());
    }

    public function testProcessorAppliesMovementToProduct(): void
    {
        $movement = $this->movement(MovementType::IN, 5);

        $this->processor($this->persistStub(), admin: false)->process($movement, $this->operation);

        self::assertSame(15, $movement->getProduct()->getQuantity());
    }

    public function testProcessorSetsDelta(): void
    {
        $out = $this->movement(MovementType::OUT, 3);
        $this->processor($this->persistStub(), admin: false)->process($out, $this->operation);
        self::assertSame(-3, $out->getDelta());

        $adjustment = $this->movement(MovementType::ADJUSTMENT, 4, 'Inventaire');
        $this->processor($this->persistStub(), admin: true)->process($adjustment, $this->operation);
        self::assertSame(-6, $adjustment->getDelta());
    }

    public function testProcessorDelegatesToPersistProcessorAndReturnsItsResult(): void
    {
        $movement = $this->movement(MovementType::IN, 5);
        $persist = $this->createMock(ProcessorInterface::class);
        $persist->expects(self::once())->method('process')
            ->with($movement, $this->operation)
            ->willReturn($movement);

        self::assertSame($movement, $this->processor($persist, admin: false)->process($movement, $this->operation));
    }

    public function testProcessorDoesNotPersistWhenStockInsufficient(): void
    {
        $movement = $this->movement(MovementType::OUT, 5, initial: 2);
        $persist = $this->createMock(ProcessorInterface::class);
        $persist->expects(self::never())->method('process');

        $this->expectException(InsufficientStockException::class);

        $this->processor($persist, admin: false)->process($movement, $this->operation);
    }

    public function testAdjustmentByNonAdminIsDeniedAndNothingChanges(): void
    {
        $movement = $this->movement(MovementType::ADJUSTMENT, 0, 'Inventaire');
        $persist = $this->createMock(ProcessorInterface::class);
        $persist->expects(self::never())->method('process');

        try {
            $this->processor($persist, admin: false)->process($movement, $this->operation);
            self::fail('AccessDeniedException expected');
        } catch (AccessDeniedException) {
        }

        self::assertSame(10, $movement->getProduct()->getQuantity());
        self::assertNull($movement->getUser());
    }

    public function testInOutByNonAdminIsAllowed(): void
    {
        $movement = $this->movement(MovementType::IN, 5);
        $persist = $this->createMock(ProcessorInterface::class);
        $persist->expects(self::once())->method('process')->willReturn($movement);

        $this->processor($persist, admin: false)->process($movement, $this->operation);
    }

    public function testProcessorThrowsWithoutAuthenticatedUser(): void
    {
        $this->tokenStorage = new TokenStorage();

        $this->expectException(\LogicException::class);

        $this->processor($this->persistStub(), admin: false)->process($this->movement(MovementType::IN, 5), $this->operation);
    }

    private function processor(ProcessorInterface $persist, bool $admin): StockMovementProcessor
    {
        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn($admin);

        return new StockMovementProcessor($persist, $this->tokenStorage, $authorizationChecker);
    }

    private function persistStub(): ProcessorInterface
    {
        $persist = $this->createStub(ProcessorInterface::class);
        $persist->method('process')->willReturnArgument(0);

        return $persist;
    }

    private function movement(MovementType $type, int $quantity, ?string $reason = null, int $initial = 10): StockMovement
    {
        $product = (new Product())->setSku('SKU-001');
        $product->applyMovement(MovementType::IN, $initial);

        return (new StockMovement())
            ->setProduct($product)
            ->setType($type)
            ->setQuantity($quantity)
            ->setReason($reason);
    }
}
