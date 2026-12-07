<?php

declare(strict_types=1);

namespace NandorDudas\Result\Tests;

use Exception;
use NandorDudas\Result\Tests\Fixtures\ConfigError;
use NandorDudas\Result\Tests\Fixtures\InvalidJson;
use NandorDudas\Result\Tests\Fixtures\Json;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TypeError;
use UnexpectedValueException;

use function NandorDudas\Result\err;
use function NandorDudas\Result\ok;
use function NandorDudas\Result\try_catch;

/**
 * @covers \NandorDudas\Result\try_catch
 */
final class TryCatchTest extends TestCase
{
    public function testTryCatchReturnsTheValue(): void
    {
        static::assertEquals(
            ok(['port' => 8080]),
            try_catch(static function () {
                return Json::decode('{"port": 8080}', true);
            })
        );
    }

    public function testTryCatchTurnsAnExceptionIntoErr(): void
    {
        $result = try_catch(static function () {
            return Json::decode('{oops', true);
        });

        static::assertInstanceOf(UnexpectedValueException::class, $result->unwrapErr());
    }

    public function testTryCatchMapsTheException(): void
    {
        $result = try_catch(
            static function () {
                return Json::decode('{oops', true);
            },
            [self::class, 'invalidJson']
        );

        static::assertEquals(err(new InvalidJson()), $result);
    }

    public function testTryCatchMapperCanRethrowWhatItDoesNotExpect(): void
    {
        $this->expectException(RuntimeException::class);

        try_catch(
            static function () {
                throw new RuntimeException('disk on fire');
            },
            [self::class, 'invalidJson']
        );
    }

    public function testTryCatchNeverCatchesAnError(): void
    {
        $this->expectException(TypeError::class);

        try_catch(static function () {
            throw new TypeError('a defect, not an expected failure');
        });
    }

    /**
     * Maps the one exception the tests expect and rethrows the rest.
     *
     * @throws Exception
     */
    public static function invalidJson(Exception $e): ConfigError
    {
        if ($e instanceof UnexpectedValueException) {
            return new InvalidJson();
        }

        throw $e;
    }
}
