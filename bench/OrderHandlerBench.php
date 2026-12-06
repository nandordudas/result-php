<?php

declare(strict_types=1);

namespace NandorDudas\Result\Benchmarks;

use Generator;
use JsonException;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\ParamProviders;
use PhpBench\Attributes\Revs;

/**
 * A realistic workload: the same order handler in each style (ThrowingOrderHandler, OrderHandler). One revolution handles 100 requests, at 0%,
 * 10% and 50% invalid input (half of them malformed JSON, half an invalid field), at each stack
 * depth.
 */
#[BeforeMethods('setUp')]
#[ParamProviders(['provideFailureRates', 'provideDepths'])]
#[Revs(100)]
final class OrderHandlerBench
{
    private const string VALID = '{"sku": "A-1", "quantity": 3, "unitPrice": 9.5}';
    private const string INVALID_FIELD = '{"sku": "A-1", "quantity": -1, "unitPrice": 9.5}';
    private const string INVALID_JSON = '{"sku": "A-1", "quantity": 3,';

    /** @var list<string> */
    private array $bodies = [];

    /**
     * @return Generator<string, array{failures: int}>
     */
    public function provideFailureRates(): Generator
    {
        yield '0% invalid' => ['failures' => 0];
        yield '10% invalid' => ['failures' => 10];
        yield '50% invalid' => ['failures' => 50];
    }

    /**
     * @return Generator<string, array{depth: int}>
     */
    public function provideDepths(): Generator
    {
        yield from CallStack::depths();
    }

    /**
     * @param array{failures: int, depth: int} $params
     */
    public function setUp(array $params): void
    {
        for ($i = 0; $i < 100; $i++) {
            $this->bodies[] = match (true) {
                $i >= $params['failures'] => self::VALID,
                ($i % 2) === 0 => self::INVALID_JSON,
                default => self::INVALID_FIELD,
            };
        }
    }

    /**
     * @param array{failures: int, depth: int} $params
     */
    public function benchThrowCatch(array $params): int
    {
        return $this->countFailures($params['depth'], static function (string $body): bool {
            try {
                ThrowingOrderHandler::handle($body);

                return false;
            } catch (JsonException|InvalidOrder) {
                return true;
            }
        });
    }

    /**
     * @param array{failures: int, depth: int} $params
     */
    public function benchResultAndThen(array $params): int
    {
        return $this->countFailures($params['depth'], static fn(string $body): bool => OrderHandler::andThen(
            $body,
        )->isErr());
    }

    /**
     * @param array{failures: int, depth: int} $params
     */
    public function benchResultManual(array $params): int
    {
        return $this->countFailures($params['depth'], static fn(string $body): bool => OrderHandler::manual(
            $body,
        )->isErr());
    }

    /**
     * @param array{failures: int, depth: int} $params
     */
    public function benchResultNoThrow(array $params): int
    {
        return $this->countFailures($params['depth'], static fn(string $body): bool => OrderHandler::noThrow(
            $body,
        )->isErr());
    }

    /**
     * @param array{failures: int, depth: int} $params
     */
    public function benchResultGen(array $params): int
    {
        return $this->countFailures($params['depth'], static fn(string $body): bool => OrderHandler::gen(
            $body,
        )->isErr());
    }

    /**
     * Handles every body at the given stack depth.
     *
     * @param callable(string): bool $handle true when the request failed
     */
    private function countFailures(int $depth, callable $handle): int
    {
        return CallStack::at($depth, function () use ($handle): int {
            $failures = 0;
            foreach ($this->bodies as $body) {
                $failures += $handle($body) ? 1 : 0;
            }

            return $failures;
        });
    }
}
