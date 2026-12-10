<?php

declare(strict_types=1);

namespace Plumber\Result\Benchmarks;

use JsonException;
use Plumber\Result\Result;

use function Plumber\Result\try_catch;

/**
 * What wrapping a throwing call in try_catch() costs when nothing throws: the same decode in a
 * plain try/catch block and through try_catch().
 */
final class TryCatchBench
{
    private string $json = '{"sku": "A-1", "quantity": 3}';

    public function benchTryBlock(): mixed
    {
        try {
            return json_decode($this->json, associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
    }

    /**
     * @return Result<mixed, ParseError>
     */
    public function benchTryCatch(): Result
    {
        return try_catch(
            fn(): mixed => json_decode($this->json, associative: true, flags: JSON_THROW_ON_ERROR),
            static fn(): ParseError => ParseError::NotAnInteger,
        );
    }
}
