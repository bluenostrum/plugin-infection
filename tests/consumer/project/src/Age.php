<?php

declare(strict_types=1);

namespace Consumer;

/** The class Infection mutates in the consumer project the shipped configuration is run against. */
final readonly class Age
{
    private const int ADULTHOOD = 18;

    public static function isAdult(int $years): bool
    {
        return $years >= self::ADULTHOOD;
    }
}
