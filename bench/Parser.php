<?php

declare(strict_types=1);

namespace NandorDudas\Result\Benchmarks;

use InvalidArgumentException;
use NandorDudas\Result\Result;

use function NandorDudas\Result\err;
use function NandorDudas\Result\ok;

/**
 * The same integer parser in both styles, shared by the micro-benchmarks.
 */
final class Parser
{
    public static function toIntOrThrow(string $raw): int
    {
        $n = filter_var($raw, FILTER_VALIDATE_INT);

        return $n === false ? throw new InvalidArgumentException("not an integer: {$raw}") : $n;
    }

    /**
     * @return Result<int, ParseError>
     */
    public static function toInt(string $raw): Result
    {
        $n = filter_var($raw, FILTER_VALIDATE_INT);

        return $n === false ? err(ParseError::NotAnInteger) : ok($n);
    }
}
