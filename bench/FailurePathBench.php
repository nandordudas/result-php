<?php

declare(strict_types=1);

namespace NandorDudas\Result\Benchmarks;

use Generator;
use InvalidArgumentException;
use PhpBench\Attributes\ParamProviders;
use PhpBench\Attributes\Revs;

/**
 * Expected failure, the main performance argument for Result. One revolution handles 100
 * failures at the given stack depth.
 */
#[ParamProviders('provideDepths')]
#[Revs(100)]
final class FailurePathBench
{
    /**
     * @return Generator<string, array{depth: int}>
     */
    public function provideDepths(): Generator
    {
        yield from CallStack::depths();
    }

    /**
     * @param array{depth: int} $params
     */
    public function benchThrowAndCatch(array $params): int
    {
        return CallStack::at($params['depth'], static function (): int {
            $failures = 0;
            for ($i = 0; $i < 100; $i++) {
                try {
                    Parser::toIntOrThrow('x');
                } catch (InvalidArgumentException) {
                    $failures++;
                }
            }

            return $failures;
        });
    }

    /**
     * @param array{depth: int} $params
     */
    public function benchReturnErr(array $params): int
    {
        return CallStack::at($params['depth'], static function (): int {
            $failures = 0;
            for ($i = 0; $i < 100; $i++) {
                $failures += Parser::toInt('x')->isErr() ? 1 : 0;
            }

            return $failures;
        });
    }
}
