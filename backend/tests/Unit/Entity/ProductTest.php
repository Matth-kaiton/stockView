<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Product;
use App\Enum\MovementType;
use App\Exception\InsufficientStockException;
use App\Exception\StockLimitExceededException;
use PHPUnit\Framework\TestCase;

final class ProductTest extends TestCase
{
    private Product $product;

    protected function setUp(): void
    {
        $this->product = (new Product())->setSku('SKU-001');
        $this->product->applyMovement(MovementType::IN, 10);
    }

    public function testInIncreasesQuantityAndReturnsPositiveDelta(): void
    {
        self::assertSame(5, $this->product->applyMovement(MovementType::IN, 5));
        self::assertSame(15, $this->product->getQuantity());
    }

    public function testOutDecreasesQuantityAndReturnsNegativeDelta(): void
    {
        self::assertSame(-4, $this->product->applyMovement(MovementType::OUT, 4));
        self::assertSame(6, $this->product->getQuantity());
    }

    public function testOutDownToZeroIsAllowed(): void
    {
        self::assertSame(-10, $this->product->applyMovement(MovementType::OUT, 10));
        self::assertSame(0, $this->product->getQuantity());
    }

    public function testOutBeyondStockThrows(): void
    {
        $this->expectException(InsufficientStockException::class);
        $this->expectExceptionMessage('SKU-001');

        $this->product->applyMovement(MovementType::OUT, 11);
    }

    public function testInsufficientStockLeavesQuantityUnchanged(): void
    {
        try {
            $this->product->applyMovement(MovementType::OUT, 11);
            self::fail('InsufficientStockException expected');
        } catch (InsufficientStockException) {
        }

        self::assertSame(10, $this->product->getQuantity());
    }

    public function testAdjustmentSetsTargetAndReturnsDifference(): void
    {
        self::assertSame(-4, $this->product->applyMovement(MovementType::ADJUSTMENT, 6));
        self::assertSame(6, $this->product->getQuantity());
    }

    public function testAdjustmentUpReturnsPositiveDelta(): void
    {
        self::assertSame(3, $this->product->applyMovement(MovementType::ADJUSTMENT, 13));
        self::assertSame(13, $this->product->getQuantity());
    }

    public function testAdjustmentToZeroIsAllowed(): void
    {
        self::assertSame(-10, $this->product->applyMovement(MovementType::ADJUSTMENT, 0));
        self::assertSame(0, $this->product->getQuantity());
    }

    public function testAdjustmentToSameQuantityReturnsZero(): void
    {
        self::assertSame(0, $this->product->applyMovement(MovementType::ADJUSTMENT, 10));
        self::assertSame(10, $this->product->getQuantity());
    }

    public function testInBeyondIntegerLimitThrows(): void
    {
        $this->expectException(StockLimitExceededException::class);

        $this->product->applyMovement(MovementType::IN, 2147483640);
    }

    public function testAdjustmentBeyondIntegerLimitThrows(): void
    {
        $this->expectException(StockLimitExceededException::class);

        $this->product->applyMovement(MovementType::ADJUSTMENT, 2147483648);
    }

    public function testStockLimitExceededLeavesQuantityUnchanged(): void
    {
        try {
            $this->product->applyMovement(MovementType::IN, 2147483640);
            self::fail('StockLimitExceededException expected');
        } catch (StockLimitExceededException) {
        }

        self::assertSame(10, $this->product->getQuantity());
    }

    public function testAdjustmentToIntegerLimitIsAllowed(): void
    {
        self::assertSame(2147483637, $this->product->applyMovement(MovementType::ADJUSTMENT, 2147483647));
        self::assertSame(2147483647, $this->product->getQuantity());
    }
}
