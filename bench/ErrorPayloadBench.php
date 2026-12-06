<?php

declare(strict_types=1);

namespace NandorDudas\Result\Benchmarks;

use Exception;
use Generator;
use PhpBench\Attributes\ParamProviders;
use PhpBench\Attributes\Revs;

use function NandorDudas\Result\err;

/**
 * What an Err carries. An exception captures the stack when it is constructed, even when it is
 * never thrown; an enum case is a shared singleton. One revolution builds 100 Errs.
 */
#[ParamProviders('provideDepths')]
#[Revs(100)]
final class ErrorPayloadBench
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
    public function benchException(array $params): int
    {
        return CallStack::at($params['depth'], static function (): int {
            $errors = [];
            for ($i = 0; $i < 100; $i++) {
                $errors[] = err(new Exception('not an integer'));
            }

            return count($errors);
        });
    }

    /**
     * @param array{depth: int} $params
     */
    public function benchEnumCase(array $params): int
    {
        return CallStack::at($params['depth'], static function (): int {
            $errors = [];
            for ($i = 0; $i < 100; $i++) {
                $errors[] = err(ParseError::NotAnInteger);
            }

            return count($errors);
        });
    }
}
