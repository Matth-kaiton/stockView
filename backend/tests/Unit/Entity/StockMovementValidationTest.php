<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Category;
use App\Entity\Product;
use App\Entity\StockMovement;
use App\Enum\MovementType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validation;

final class StockMovementValidationTest extends TestCase
{
    public function testInWithPositiveQuantityIsValid(): void
    {
        self::assertCount(0, $this->validate($this->movement(MovementType::IN, 5)));
    }

    public function testInWithZeroQuantityIsInvalid(): void
    {
        $violations = $this->validate($this->movement(MovementType::IN, 0));

        self::assertSame(['quantity'], $this->paths($violations));
    }

    public function testOutWithZeroQuantityIsInvalid(): void
    {
        $violations = $this->validate($this->movement(MovementType::OUT, 0));

        self::assertContains('quantity', $this->paths($violations));
    }

    public function testNegativeQuantityIsInvalid(): void
    {
        $violations = $this->validate($this->movement(MovementType::IN, -1));

        self::assertContains('quantity', $this->paths($violations));
    }

    public function testAdjustmentToZeroWithReasonIsValid(): void
    {
        self::assertCount(0, $this->validate($this->movement(MovementType::ADJUSTMENT, 0, 'Inventaire')));
    }

    public function testAdjustmentWithoutReasonIsInvalid(): void
    {
        foreach ([null, '   '] as $reason) {
            $violations = $this->validate($this->movement(MovementType::ADJUSTMENT, 3, $reason));

            self::assertContains('reason', $this->paths($violations), var_export($reason, true));
        }
    }

    public function testAdjustmentNegativeIsInvalid(): void
    {
        $violations = $this->validate($this->movement(MovementType::ADJUSTMENT, -1, 'x'));

        self::assertContains('quantity', $this->paths($violations));
    }

    public function testMovementOnArchivedProductIsInvalid(): void
    {
        $violations = $this->validate($this->movement(MovementType::IN, 5, archived: true));

        self::assertContains('product', $this->paths($violations));
    }

    public function testQuantityAboveIntegerLimitIsInvalid(): void
    {
        $violations = $this->validate($this->movement(MovementType::IN, 2147483648));

        self::assertContains('quantity', $this->paths($violations));
    }

    public function testQuantityAtIntegerLimitIsValid(): void
    {
        self::assertCount(0, $this->validate($this->movement(MovementType::IN, 2147483647)));
    }

    private function movement(MovementType $type, int $quantity, ?string $reason = null, bool $archived = false): StockMovement
    {
        $product = (new Product())
            ->setSku('SKU-001')
            ->setName('Clavier')
            ->setPrice('19.90')
            ->setCategory((new Category())->setName('informatique'))
            ->setArchived($archived);

        return (new StockMovement())
            ->setProduct($product)
            ->setType($type)
            ->setQuantity($quantity)
            ->setReason($reason);
    }

    private function validate(StockMovement $movement): ConstraintViolationListInterface
    {
        return Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()->validate($movement);
    }

    /** @return list<string> */
    private function paths(ConstraintViolationListInterface $violations): array
    {
        $paths = [];
        foreach ($violations as $violation) {
            $paths[] = $violation->getPropertyPath();
        }

        return $paths;
    }
}
