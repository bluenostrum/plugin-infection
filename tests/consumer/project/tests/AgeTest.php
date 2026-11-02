<?php

declare(strict_types=1);

namespace Consumer\Tests;

use Consumer\Age;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

#[CoversClass(Age::class)]
final class AgeTest extends TestCase
{
    #[TestDox('Eighteen years is adult')]
    public function testEighteenYearsIsAdult(): void
    {
        Assert::assertTrue(Age::isAdult(18));
    }

    #[TestDox('Seventeen years is not adult')]
    public function testSeventeenYearsIsNotAdult(): void
    {
        Assert::assertFalse(Age::isAdult(17));
    }
}
