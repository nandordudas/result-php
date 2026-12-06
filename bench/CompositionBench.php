<?php

declare(strict_types=1);

namespace NandorDudas\Result\Benchmarks;

use Generator;
use NandorDudas\Result\Err;
use NandorDudas\Result\Ok;
use NandorDudas\Result\Result;

use function NandorDudas\Result\gen;
use function NandorDudas\Result\ok;

/**
 * Three ways to combine two steps that can fail.
 */
final class CompositionBench
{
    /**
     * @return Result<int, ParseError>
     */
    public function benchManualChecks(): Result
    {
        $a = Parser::toInt('1');
        if ($a->isErr()) {
            return $a;
        }

        $b = Parser::toInt('2');
        if ($b->isErr()) {
            return $b;
        }

        return ok($a->unwrap() + $b->unwrap());
    }

    /**
     * @return Result<int, ParseError>
     */
    public function benchAndThen(): Result
    {
        return Parser::toInt('1')->andThen(static fn(int $a): Result => Parser::toInt('2')->map(
            static fn(int $b): int => $a + $b,
        ));
    }

    /**
     * @return Result<int, ParseError>
     */
    public function benchGen(): Result
    {
        return gen(
            /** @return Generator<int, Err<ParseError>, mixed, Ok<int>> */
            static function (): Generator {
                $a = yield from Parser::toInt('1')->bind();
                $b = yield from Parser::toInt('2')->bind();

                return ok($a + $b);
            },
        );
    }
}
