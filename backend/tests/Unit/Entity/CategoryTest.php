<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Category;
use PHPUnit\Framework\TestCase;

final class CategoryTest extends TestCase
{
    public function testSetNameTrimsAndLowercases(): void
    {
        $category = (new Category())->setName('  Informatique ');

        self::assertSame('informatique', $category->getName());
    }

    public function testSetNameLowercasesMultibyte(): void
    {
        // strtolower() would leave 'É' untouched: mb_strtolower() is required
        $category = (new Category())->setName('ÉLEC');

        self::assertSame('élec', $category->getName());
    }
}
