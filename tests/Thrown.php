<?php

declare(strict_types=1);

namespace NandorDudas\Result\Tests;

use NandorDudas\Result\Exception\UnwrapError;
use PHPUnit\Framework\AssertionFailedError;

/**
 * Runs `$f` and returns the `UnwrapError` it throws, so a test can inspect `$cause`.
 */
final class Thrown
{
    /**
     * @param callable(): mixed $f
     */
    public static function unwrapError(callable $f): UnwrapError
    {
        try {
            $f();
        } catch (UnwrapError $error) { // @mago-expect analysis:avoid-catching-error
            return $error;
        }

        throw new AssertionFailedError('Expected an UnwrapError');
    }
}
