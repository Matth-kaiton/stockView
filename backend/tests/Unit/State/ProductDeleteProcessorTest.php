<?php

declare(strict_types=1);

namespace App\Tests\Unit\State;

use ApiPlatform\Metadata\Delete;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Product;
use App\Exception\ProductHasMovementsException;
use App\Repository\StockMovementRepository;
use App\State\ProductDeleteProcessor;
use PHPUnit\Framework\TestCase;

final class ProductDeleteProcessorTest extends TestCase
{
    private Product $product;
    private Delete $operation;

    protected function setUp(): void
    {
        $this->product = (new Product())->setSku('SKU-001');
        $this->operation = new Delete();
    }

    public function testDeleteIsRefusedWhenProductHasMovements(): void
    {
        $remove = $this->createMock(ProcessorInterface::class);
        $remove->expects(self::never())->method('process');

        $this->expectException(ProductHasMovementsException::class);
        $this->expectExceptionMessage('SKU-001');

        $this->processor($remove, movements: 3)->process($this->product, $this->operation);
    }

    public function testDeleteIsDelegatedWhenProductHasNoMovements(): void
    {
        $remove = $this->createMock(ProcessorInterface::class);
        $remove->expects(self::once())->method('process')
            ->with($this->product, $this->operation)
            ->willReturn($this->product);

        self::assertSame($this->product, $this->processor($remove, movements: 0)->process($this->product, $this->operation));
    }

    private function processor(ProcessorInterface $remove, int $movements): ProductDeleteProcessor
    {
        $repository = $this->createMock(StockMovementRepository::class);
        $repository->expects(self::once())->method('count')->with(['product' => $this->product])->willReturn($movements);

        return new ProductDeleteProcessor($remove, $repository);
    }
}
