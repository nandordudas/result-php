<?php

declare(strict_types=1);

namespace Plumber\Result\Benchmarks;

use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\Revs;
use Plumber\Result\Result;

use function Plumber\Result\all;
use function Plumber\Result\ok;

/**
 * Collecting 1 000 Ok results into one: all() against a hand-written loop.
 */
#[BeforeMethods('setUp')]
#[Revs(200)]
final class CollectionsBench
{
    /** @var list<Result<int, string>> */
    private array $results = [];

    public function setUp(): void
    {
        for ($i = 1; $i <= 1_000; $i++) {
            $this->results[] = ok($i);
        }
    }

    /**
     * @return Result<list<int>, string>
     */
    public function benchManualLoop(): Result
    {
        $values = [];
        foreach ($this->results as $result) {
            if ($result->isErr()) {
                return $result;
            }

            $values[] = $result->unwrap();
        }

        return ok($values);
    }

    /**
     * @return Result<array<int, int>, string>
     */
    public function benchAll(): Result
    {
        return all($this->results);
    }
}
