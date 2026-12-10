<?php

declare(strict_types=1);

namespace Plumber\Result\Tests;

use Exception;
use JsonException;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\TestCase;
use Plumber\Result\Err;
use Plumber\Result\Ok;
use Plumber\Result\Tests\Fixtures\ConfigError;
use RuntimeException;
use TypeError;

use function Plumber\Result\err;
use function Plumber\Result\ok;
use function Plumber\Result\try_catch;

#[CoversFunction('Plumber\Result\try_catch')]
final class TryCatchTest extends TestCase
{
    use AssertsResults;

    public function testTryCatchReturnsTheValue(): void
    {
        static::assertSameResult(
            ok(['port' => 8080]),
            try_catch(static fn(): mixed => json_decode(
                '{"port": 8080}',
                associative: true,
                flags: JSON_THROW_ON_ERROR,
            )),
        );
    }

    public function testTryCatchDoesNotFlattenAReturnedResult(): void
    {
        $nested = try_catch(static fn(): Ok => ok(1));

        static::assertSameResult(ok(1), $nested->unwrap());
    }

    public function testTryCatchTurnsAnExceptionIntoErr(): void
    {
        $result = try_catch(static fn(): mixed => json_decode('{oops', associative: true, flags: JSON_THROW_ON_ERROR));

        static::assertInstanceOf(JsonException::class, $result->unwrapErr());
    }

    public function testTryCatchMapsTheException(): void
    {
        $result = try_catch(
            static fn(): mixed => json_decode('{oops', associative: true, flags: JSON_THROW_ON_ERROR),
            static fn(Exception $e): ConfigError => $e instanceof JsonException ? ConfigError::InvalidJson : throw $e,
        );

        static::assertSameResult(err(ConfigError::InvalidJson), $result);
    }

    public function testTryCatchMapperCanRethrowWhatItDoesNotExpect(): void
    {
        $this->expectException(RuntimeException::class);

        (void) try_catch(
            static fn(): never => throw new RuntimeException('disk on fire'),
            static fn(Exception $e): ConfigError => $e instanceof JsonException ? ConfigError::InvalidJson : throw $e,
        );
    }

    public function testTryCatchNeverCatchesAnError(): void
    {
        $this->expectException(TypeError::class);

        (void) try_catch(static fn(): never => throw new TypeError('a defect, not an expected failure'));
    }
}
