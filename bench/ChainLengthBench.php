<?php

declare(strict_types=1);

namespace Plumber\Result\Benchmarks;

use Generator;
use PhpBench\Attributes\ParamProviders;
use Plumber\Result\Err;
use Plumber\Result\Result;

use function Plumber\Result\gen;
use function Plumber\Result\ok;

/**
 * How the cost grows with the number of steps that can fail: every style parses and adds the
 * same `$steps` integers.
 */
#[ParamProviders('provideSteps')]
final class ChainLengthBench
{
    /**
     * @return Generator<string, array{steps: int}>
     */
    public function provideSteps(): Generator
    {
        yield '2 steps' => ['steps' => 2];
        yield '8 steps' => ['steps' => 8];
        yield '32 steps' => ['steps' => 32];
    }

    /**
     * @param array{steps: int} $params
     *
     * @return Result<int, ParseError>
     */
    public function benchManualChecks(array $params): Result
    {
        $sum = 0;
        for ($i = 0; $i < $params['steps']; $i++) {
            $n = Parser::toInt('1');
            if ($n->isErr()) {
                return $n;
            }

            $sum += $n->value;
        }

        return ok($sum);
    }

    /**
     * @param array{steps: int} $params
     *
     * @return Result<int, ParseError>
     */
    public function benchAndThen(array $params): Result
    {
        $result = ok(0);
        for ($i = 0; $i < $params['steps']; $i++) {
            $result = $result->andThen(static fn(int $sum): Result => Parser::toInt('1')->map(
                static fn(int $n): int => $sum + $n,
            ));
        }

        return $result;
    }

    /**
     * @param array{steps: int} $params
     *
     * @return Result<int, ParseError>
     */
    public function benchGen(array $params): Result
    {
        $steps = $params['steps'];

        return gen(
            /** @return Generator<int, Err<ParseError>, mixed, Result<int, never>> */
            static function () use ($steps): Generator {
                $sum = 0;
                for ($i = 0; $i < $steps; $i++) {
                    $sum += yield from Parser::toInt('1')->bind();
                }

                return ok($sum);
            },
        );
    }
}
