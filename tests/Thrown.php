<?php

declare(strict_types=1);

namespace Plumber\Result\Tests;

use PHPUnit\Framework\AssertionFailedError;
use Plumber\Result\Exception\UnwrapError;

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
