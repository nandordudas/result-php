<?php

declare(strict_types=1);

namespace Plumber\Result\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Plumber\Result\Err;
use Plumber\Result\Exception\ResultException;
use Plumber\Result\Exception\UnwrapError;
use Plumber\Result\Ok;
use Plumber\Result\Result;
use Plumber\Result\Tests\Fixtures\ConfigError;
use Plumber\Result\Tests\Fixtures\NotFound;
use Plumber\Result\Tests\Fixtures\Timeout;

use function Plumber\Result\err;
use function Plumber\Result\ok;

#[CoversClass(Ok::class)]
#[CoversClass(Err::class)]
#[CoversClass(UnwrapError::class)]
final class ResultTest extends TestCase
{
    use AssertsResults;

    public function testVariantsAndProperties(): void
    {
        static::assertTrue(Typed::result(ok(42))->isOk());
        static::assertFalse(Typed::result(ok(42))->isErr());
        static::assertFalse(Typed::result(err('boom'))->isOk());
        static::assertTrue(Typed::result(err('boom'))->isErr());
        static::assertSame(42, ok(42)->value);
        static::assertSame('boom', err('boom')->error);
    }

    public function testMapTransformsOnlyTheValue(): void
    {
        static::assertSameResult(ok(42), ok(21)->map(static fn(int $n): int => $n * 2));

        $err = err('boom');
        static::assertSame($err, $err->map(static fn(): never => static::fail('map ran on Err')));
    }

    public function testMapErrTransformsOnlyTheError(): void
    {
        static::assertSameResult(err('BOOM'), err('boom')->mapErr(strtoupper(...)));

        $ok = ok(1);
        static::assertSame($ok, $ok->mapErr(static fn(): never => static::fail('mapErr ran on Ok')));
    }

    public function testAndThenChainsAStepThatCanFail(): void
    {
        $half = static fn(int $n): Result => ($n % 2) === 0 ? ok(intdiv($n, num2: 2)) : err('odd');

        static::assertSameResult(ok(21), ok(42)->andThen($half));
        static::assertSameResult(err('odd'), ok(21)->andThen($half));

        $err = err('first');
        static::assertSame($err, $err->andThen($half));
    }

    public function testEnsureTurnsARejectedValueIntoAnErr(): void
    {
        $even = static fn(int $n): bool => ($n % 2) === 0;
        $odd = static fn(int $n): string => "{$n} is odd";

        $ok = ok(42);
        static::assertSame($ok, $ok->ensure($even, $odd));
        static::assertSameResult(err('21 is odd'), ok(21)->ensure($even, $odd));

        $called = false;
        $spy = static function () use (&$called): bool {
            $called = true;

            return true;
        };
        $err = err('first');
        static::assertSame($err, $err->ensure($spy, $spy));
        static::assertFalse($called);
    }

    public function testOrElseRecovers(): void
    {
        static::assertSameResult(ok(3000), err('missing')->orElse(static fn(): Ok => ok(3000)));
        static::assertSameResult(err('still'), err('missing')->orElse(static fn(): Err => err('still')));

        $ok = ok(1);
        static::assertSame($ok, $ok->orElse(static fn(): never => static::fail('orElse ran on Ok')));
    }

    public function testCatchRecoversAnEnumCase(): void
    {
        $recovered = err(
            ConfigError::BadPort,
        )->catch(ConfigError::BadPort, static fn(ConfigError $e): Ok => ok($e->name));
        static::assertSameResult(ok('BadPort'), $recovered);

        $other = err(ConfigError::InvalidJson);
        static::assertSame($other, $other->catch(ConfigError::BadPort, static fn(): never => static::fail(
            'wrong case',
        )));
    }

    public function testCatchRecoversAnErrorClass(): void
    {
        $notFound = new NotFound('user 7');
        $recovered = err($notFound)->catch(NotFound::class, static fn(NotFound $e): Ok => ok($e->getMessage()));
        static::assertSameResult(ok('user 7'), $recovered);

        $timeout = err(new Timeout());
        static::assertSame($timeout, $timeout->catch(NotFound::class, static fn(): never => static::fail(
            'wrong class',
        )));

        $scalar = err('not an object');
        static::assertSame($scalar, $scalar->catch(NotFound::class, static fn(): never => static::fail('scalar')));

        $ok = ok(1);
        static::assertSame($ok, $ok->catch(NotFound::class, static fn(): never => static::fail('catch ran on Ok')));
    }

    public function testInspectRunsASideEffectAndReturnsTheSameInstance(): void
    {
        $seen = [];
        $ok = ok(1);
        $err = err('e');

        static::assertSame($ok, $ok->inspect(static function (int $v) use (&$seen): void {
            $seen[] = "value {$v}";
        }));
        static::assertSame($ok, $ok->inspectErr(static function () use (&$seen): void {
            $seen[] = 'inspectErr on Ok';
        }));
        static::assertSame($err, $err->inspect(static function () use (&$seen): void {
            $seen[] = 'inspect on Err';
        }));
        static::assertSame($err, $err->inspectErr(static function (string $e) use (&$seen): void {
            $seen[] = "error {$e}";
        }));

        static::assertSame(['value 1', 'error e'], $seen);
    }

    public function testMatchHandlesBothOutcomes(): void
    {
        $describe = static fn(Result $r): string => Typed::result($r)->match(
            ok: static fn(int $v): string => "ok {$v}",
            err: static fn(string $e): string => "err {$e}",
        );

        static::assertSame('ok 1', $describe(ok(1)));
        static::assertSame('err x', $describe(err('x')));
    }

    public function testUnwrapFamily(): void
    {
        static::assertSame(1, ok(1)->unwrap());
        static::assertSame(1, ok(1)->expect('needed'));
        static::assertSame(1, ok(1)->unwrapOr(2));
        static::assertSame(1, ok(1)->unwrapOrElse(static fn(): never => static::fail('unwrapOrElse ran on Ok')));
        static::assertSame('e', err('e')->unwrapErr());
        static::assertSame(2, err('e')->unwrapOr(2));
        static::assertSame(
            'fallback for e',
            err('e')->unwrapOrElse(static fn(string $e): string => "fallback for {$e}"),
        );
    }

    public function testUnwrapOnErrThrowsWithTheErrorAsCause(): void
    {
        $cause = new NotFound('user 7');

        $e = Thrown::unwrapError(static fn(): never => err($cause)->unwrap());
        static::assertSame('Called unwrap() on Err', $e->getMessage());
        static::assertSame($cause, $e->cause);
        static::assertSame($cause, $e->getPrevious());
    }

    public function testExpectOnErrThrowsWithTheGivenMessage(): void
    {
        $e = Thrown::unwrapError(static fn(): never => err('missing')->expect('config is required'));
        static::assertSame('config is required', $e->getMessage());
        static::assertSame('missing', $e->cause);
        static::assertNull($e->getPrevious());
    }

    public function testUnwrapErrOnOkThrowsWithTheValueAsCause(): void
    {
        $e = Thrown::unwrapError(static fn(): never => ok(5)->unwrapErr());
        static::assertSame('Called unwrapErr() on Ok', $e->getMessage());
        static::assertSame(5, $e->cause);
    }

    public function testUnwrapErrorIsADefectOfThisLibrary(): void
    {
        $e = Thrown::unwrapError(static fn(): mixed => Typed::result(err('e'))->unwrap());

        static::assertInstanceOf(\Error::class, $e);
        static::assertInstanceOf(ResultException::class, $e);
    }

    public function testToArray(): void
    {
        static::assertSame(['ok' => true, 'value' => 1], ok(1)->toArray());
        static::assertSame(['ok' => false, 'error' => 'e'], err('e')->toArray());
    }

    public function testJsonSerialize(): void
    {
        static::assertSame('{"ok":true,"value":{"port":8080}}', json_encode(ok(['port' => 8080])));
        static::assertSame('{"ok":false,"error":"InvalidJson"}', json_encode(err('InvalidJson')));
        // The payload is kept as is: map a Throwable with mapErr() before it crosses a boundary.
        static::assertSame('{"ok":false,"error":{}}', json_encode(err(new NotFound('user 7'))));
    }
}
