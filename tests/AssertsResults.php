<?php

declare(strict_types=1);

namespace Plumber\Result\Tests;

use PHPUnit\Framework\TestCase;
use Plumber\Result\Result;

/**
 * Strict comparison of two results: `assertEquals()` would treat `ok(0)` and `ok('0')`, or
 * `ok(null)` and `ok(false)`, as equal, so a coercing bug would pass.
 *
 * @phpstan-require-extends TestCase
 */
trait AssertsResults
{
    /**
     * @param Result<mixed, mixed> $expected
     * @param Result<mixed, mixed> $actual
     */
    private static function assertSameResult(Result $expected, Result $actual, string $message = ''): void
    {
        static::assertSame($expected::class, $actual::class, $message);
        static::assertSame($expected->toArray(), $actual->toArray(), $message);
    }
}
