<?php

declare(strict_types=1);

namespace Plumber\Result\Benchmarks;

use Plumber\Result\Result;

use function Plumber\Result\ok;

/**
 * The price of the happy path: plain code against a Result chain doing the same work.
 */
final class SuccessPathBench
{
    private string $input = '21';

    public function benchPlain(): ?int
    {
        $n = filter_var($this->input, FILTER_VALIDATE_INT);

        return $n === false ? null : ($n * 2) + 1;
    }

    /**
     * @return Result<int, ParseError>
     */
    public function benchMapMap(): Result
    {
        return Parser::toInt($this->input)
            ->map(static fn(int $n): int => $n * 2)
            ->map(static fn(int $n): int => $n + 1);
    }

    /**
     * @return Result<int, ParseError>
     */
    public function benchAndThen(): Result
    {
        return Parser::toInt($this->input)->andThen(static fn(int $n): Result => ok(($n * 2) + 1));
    }
}
