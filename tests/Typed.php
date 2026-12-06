<?php

declare(strict_types=1);

namespace NandorDudas\Result\Tests;

use NandorDudas\Result\Result;

/**
 * Hides the concrete variant from the analyzers, as a function declared to return `Result` would.
 */
final class Typed
{
    /**
     * @param Result<int, string> $result
     *
     * @return Result<int, string>
     */
    public static function result(Result $result): Result
    {
        return $result;
    }
}
