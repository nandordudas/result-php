<?php

declare(strict_types=1);

namespace Plumber\Result\Tests;

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plumber\Result\Err;
use Plumber\Result\Exception\InvalidArgumentException;
use Plumber\Result\Exception\ResultException;
use Plumber\Result\Exception\UnwrapError;
use Plumber\Result\Ok;
use Plumber\Result\Result;

use function Plumber\Result\assert_err;
use function Plumber\Result\assert_ok;
use function Plumber\Result\err;
use function Plumber\Result\from_array;
use function Plumber\Result\is_result_array;
use function Plumber\Result\ok;
use function Plumber\Result\try_catch;

#[CoversFunction('Plumber\Result\ok')]
#[CoversFunction('Plumber\Result\err')]
#[CoversFunction('Plumber\Result\assert_ok')]
#[CoversFunction('Plumber\Result\assert_err')]
#[CoversFunction('Plumber\Result\is_result_array')]
#[CoversFunction('Plumber\Result\from_array')]
final class FunctionsTest extends TestCase
{
    use AssertsResults;

    public function testConstructors(): void
    {
        static::assertSameResult(new Ok(1), ok(1));
        static::assertSameResult(new Ok(null), ok());
        static::assertSameResult(new Err('e'), err('e'));
    }

    public function testAssertOk(): void
    {
        $result = ok(1);
        assert_ok($result);
        static::assertSame(1, $result->value);

        $e = Thrown::unwrapError(static function (): void {
            assert_ok(Typed::result(err('e')), message: 'need a value');
        });
        static::assertSame('need a value', $e->getMessage());
        static::assertSame('e', $e->cause);
    }

    public function testAssertErr(): void
    {
        $result = err('e');
        assert_err($result);
        static::assertSame('e', $result->error);

        $this->expectException(UnwrapError::class);
        $this->expectExceptionMessageIs('Expected Err, got Ok');
        assert_err(Typed::result(ok(1)));
    }

    public function testAssertOkDefaultMessage(): void
    {
        $this->expectExceptionMessageIs('Expected Ok, got Err');

        assert_ok(Typed::result(err('e')));
    }

    /**
     * @return iterable<string, array{mixed, bool}>
     */
    public static function arrayShapes(): iterable
    {
        yield 'ok' => [['ok' => true, 'value' => 1], true];
        yield 'ok with null value' => [['ok' => true, 'value' => null], true];
        yield 'err' => [['ok' => false, 'error' => 'e'], true];
        yield 'ok without value' => [['ok' => true, 'error' => 'e'], false];
        yield 'err without error' => [['ok' => false, 'value' => 1], false];
        yield 'ok is not a bool' => [['ok' => 1, 'value' => 1], false];
        yield 'no ok key' => [['value' => 1], false];
        yield 'not an array' => ['{"ok":true}', false];
    }

    #[DataProvider('arrayShapes')]
    public function testIsResultArray(mixed $value, bool $expected): void
    {
        static::assertSame($expected, is_result_array($value));
    }

    public function testFromArrayRoundTripsThroughJson(): void
    {
        foreach ([ok(['port' => 8080]), err('InvalidJson'), ok(null)] as $result) {
            // @mago-expect analysis:mixed-assignment
            $json = json_decode(
                json_encode($result, JSON_THROW_ON_ERROR),
                associative: true,
                flags: JSON_THROW_ON_ERROR,
            );
            static::assertTrue(is_result_array($json));
            static::assertSameResult($result, from_array($json));
        }
    }

    public function testFromArrayRoundTripsThroughToArray(): void
    {
        foreach ([ok(['port' => 8080]), err('InvalidJson')] as $result) {
            static::assertSameResult($result, from_array($result->toArray()));
        }
    }

    public function testFromArrayRejectsAMalformedShapeWithAnException(): void
    {
        $e = try_catch(static fn(): Result => from_array(self::untrusted()))->unwrapErr();

        static::assertInstanceOf(InvalidArgumentException::class, $e);
        static::assertInstanceOf(\InvalidArgumentException::class, $e);
        static::assertInstanceOf(ResultException::class, $e);
    }

    /**
     * Untrusted data that lies about its shape: the type says Ok, the array has no value.
     *
     * @return array{ok: true, value: int}
     */
    private static function untrusted(): array
    {
        /** @var array{ok: true, value: int} */
        return json_decode('{"ok": true}', associative: true, flags: JSON_THROW_ON_ERROR);
    }

    public function testResultInterfaceIsImplementedByBoth(): void
    {
        static::assertInstanceOf(Result::class, ok(1));
        static::assertInstanceOf(Result::class, err(1));
    }
}
