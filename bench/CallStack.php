<?php

declare(strict_types=1);

namespace NandorDudas\Result\Benchmarks;

/**
 * Runs a callback under a given number of extra stack frames, as code inside a framework
 * (router, middleware, controller) does. An exception captures the whole stack when it is
 * constructed, so its cost grows with the depth; a returned Err's does not.
 */
final class CallStack
{
    /**
     * @return \Generator<string, array{depth: int}>
     */
    public static function depths(): \Generator
    {
        yield 'depth 0' => ['depth' => 0];
        yield 'depth 25' => ['depth' => 25];
        yield 'depth 50' => ['depth' => 50];
    }

    /**
     * @template T
     *
     * @param callable(): T $f
     *
     * @return T
     */
    public static function at(int $depth, callable $f): mixed
    {
        return $depth === 0 ? $f() : self::at($depth - 1, $f);
    }
}
