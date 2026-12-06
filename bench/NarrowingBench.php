<?php

declare(strict_types=1);

namespace NandorDudas\Result\Benchmarks;

use NandorDudas\Result\Ok;
use NandorDudas\Result\Result;
use PhpBench\Attributes\BeforeMethods;

use function NandorDudas\Result\err;
use function NandorDudas\Result\ok;

/**
 * Counting the Ok values of 64 results: `instanceof` against the `isOk()` method call.
 */
#[BeforeMethods('setUp')]
final class NarrowingBench
{
    /** @var list<Result<int, string>> */
    private array $results = [];

    public function setUp(): void
    {
        for ($i = 0; $i < 64; $i++) {
            $this->results[] = ($i % 3) !== 0 ? ok($i) : err('e');
        }
    }

    public function benchInstanceof(): int
    {
        $count = 0;
        foreach ($this->results as $result) {
            $count += $result instanceof Ok ? 1 : 0;
        }

        return $count;
    }

    public function benchIsOk(): int
    {
        $count = 0;
        foreach ($this->results as $result) {
            $count += $result->isOk() ? 1 : 0;
        }

        return $count;
    }
}
