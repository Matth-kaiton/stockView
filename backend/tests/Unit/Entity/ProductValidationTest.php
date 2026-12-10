<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Product;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

// validateProperty(): the class-level UniqueEntity needs Doctrine, out of scope for unit tests
final class ProductValidationTest extends TestCase
{
    public function testAlertThresholdAboveIntegerLimitIsInvalid(): void
    {
        self::assertSame(['alertThreshold'], $this->paths((new Product())->setAlertThreshold(2147483648), 'alertThreshold'));
    }

    public function testAlertThresholdAtIntegerLimitIsValid(): void
    {
        self::assertSame([], $this->paths((new Product())->setAlertThreshold(2147483647), 'alertThreshold'));
    }

    public function testWhitespaceOnlySkuIsInvalid(): void
    {
        self::assertContains('sku', $this->paths((new Product())->setSku('   '), 'sku'));
    }

    public function testWhitespaceOnlyNameIsInvalid(): void
    {
        self::assertContains('name', $this->paths((new Product())->setName('   '), 'name'));
    }

    public function testPriceWithTrailingNewlineIsInvalid(): void
    {
        self::assertSame(['price'], $this->paths((new Product())->setPrice("12.50\n"), 'price'));
    }

    public function testPriceWithTwoDecimalsIsValid(): void
    {
        self::assertSame([], $this->paths((new Product())->setPrice('12.50'), 'price'));
    }

    /** @return list<string> */
    private function paths(Product $product, string $property): array
    {
        $violations = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()->validateProperty($product, $property);

        return array_map(static fn ($violation) => $violation->getPropertyPath(), iterator_to_array($violations));
    }
}
