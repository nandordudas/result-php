<?php

declare(strict_types=1);

namespace NandorDudas\Result\Tests;

use ArrayIterator;
use Generator;
use InvalidArgumentException;
use NandorDudas\Result\Err;
use NandorDudas\Result\Ok;
use NandorDudas\Result\Result;
use NandorDudas\Result\UnwrapError;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function NandorDudas\Result\all;
use function NandorDudas\Result\assert_err;
use function NandorDudas\Result\assert_ok;
use function NandorDudas\Result\err;
use function NandorDudas\Result\from_json;
use function NandorDudas\Result\is_result_json;
use function NandorDudas\Result\ok;

#[CoversFunction('NandorDudas\Result\ok')]
#[CoversFunction('NandorDudas\Result\err')]
#[CoversFunction('NandorDudas\Result\all')]
#[CoversFunction('NandorDudas\Result\assert_ok')]
#[CoversFunction('NandorDudas\Result\assert_err')]
#[CoversFunction('NandorDudas\Result\is_result_json')]
#[CoversFunction('NandorDudas\Result\from_json')]
final class FunctionsTest extends TestCase
{
    public function testConstructors(): void
    {
        static::assertEquals(new Ok(1), ok(1));
        static::assertEquals(new Ok(null), ok());
        static::assertEquals(new Err('e'), err('e'));
    }

    public function testAllCollectsValuesAndKeepsKeys(): void
    {
        static::assertEquals(ok([1, 2]), all([ok(1), ok(2)]));
        static::assertEquals(ok(['a' => 1, 'b' => 2]), all(['a' => ok(1), 'b' => ok(2)]));
        static::assertEquals(ok([]), all(self::noResults()));
        static::assertEquals(ok([5]), all(new ArrayIterator([ok(5)])));
    }

    public function testAllReturnsTheFirstErr(): void
    {
        $first = err('first');

        static::assertSame($first, all([ok(1), $first, err('second')]));
    }

    public function testAllStopsReadingAtTheFirstErr(): void
    {
        $read = [];

        static::assertEquals(err('stop'), all(self::recordReads($read)));
        static::assertSame([0, 1], $read);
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
    public static function jsonShapes(): iterable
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

    #[DataProvider('jsonShapes')]
    public function testIsResultJson(mixed $value, bool $expected): void
    {
        static::assertSame($expected, is_result_json($value));
    }

    public function testFromJsonRoundTrip(): void
    {
        foreach ([ok(['port' => 8080]), err('InvalidJson'), ok(null)] as $result) {
            // @mago-expect analysis:mixed-assignment
            $json = json_decode(
                json_encode($result, JSON_THROW_ON_ERROR),
                associative: true,
                flags: JSON_THROW_ON_ERROR,
            );
            static::assertTrue(is_result_json($json));
            static::assertEquals($result, from_json($json));
        }
    }

    public function testFromJsonRejectsAMalformedShape(): void
    {
        $this->expectException(InvalidArgumentException::class);

        /** @phpstan-ignore argument.type, argument.templateType, argument.templateType (untrusted data that lied about its shape) */
        (void) from_json(['ok' => true]); // @mago-expect analysis:possibly-invalid-argument
    }

    /**
     * @param list<int> $read
     *
     * @param-out list<int> $read
     *
     * @return Generator<int, Result<int, string>>
     */
    private static function recordReads(array &$read): Generator
    {
        foreach ([ok(1), err('stop'), ok(3)] as $i => $result) {
            $read[] = $i;
            yield $result;
        }
    }

    /**
     * @return list<Result<int, string>>
     */
    private static function noResults(): array
    {
        return [];
    }

    public function testResultInterfaceIsImplementedByBoth(): void
    {
        static::assertInstanceOf(Result::class, ok(1));
        static::assertInstanceOf(Result::class, err(1));
    }
}
