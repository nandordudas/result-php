<?php

declare(strict_types=1);

namespace NandorDudas\Result\Tests;

use Exception;
use JsonException;
use NandorDudas\Result\Err;
use NandorDudas\Result\Ok;
use NandorDudas\Result\Tests\Fixtures\ConfigError;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TypeError;

use function NandorDudas\Result\err;
use function NandorDudas\Result\ok;
use function NandorDudas\Result\try_catch;

#[CoversFunction('NandorDudas\Result\try_catch')]
final class TryCatchTest extends TestCase
{
    public function testTryCatchReturnsTheValue(): void
    {
        static::assertEquals(
            ok(['port' => 8080]),
            try_catch(static fn(): mixed => json_decode(
                '{"port": 8080}',
                associative: true,
                flags: JSON_THROW_ON_ERROR,
            )),
        );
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

        static::assertEquals(err(ConfigError::InvalidJson), $result);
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
