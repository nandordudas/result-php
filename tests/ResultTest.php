<?php

declare(strict_types=1);

namespace NandorDudas\Result\Tests;

use NandorDudas\Result\Err;
use NandorDudas\Result\Exception\ResultException;
use NandorDudas\Result\Exception\UnwrapError;
use NandorDudas\Result\Ok;
use NandorDudas\Result\Result;
use NandorDudas\Result\Tests\Fixtures\BadPort;
use NandorDudas\Result\Tests\Fixtures\ConfigError;
use NandorDudas\Result\Tests\Fixtures\InvalidJson;
use NandorDudas\Result\Tests\Fixtures\NotFound;
use NandorDudas\Result\Tests\Fixtures\Timeout;
use PHPUnit\Framework\TestCase;

use function NandorDudas\Result\err;
use function NandorDudas\Result\ok;

/**
 * @covers \NandorDudas\Result\Ok::<public>
 * @covers \NandorDudas\Result\Err::<public>
 * @covers \NandorDudas\Result\Exception\UnwrapError
 */
final class ResultTest extends TestCase
{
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
        static::assertEquals(ok(42), ok(21)->map(static function (int $n): int { return $n * 2; }));

        $err = err('boom');
        static::assertSame($err, $err->map(static function () { static::fail('map ran on Err'); }));
    }

    public function testMapErrTransformsOnlyTheError(): void
    {
        static::assertEquals(err('BOOM'), err('boom')->mapErr('strtoupper'));

        $ok = ok(1);
        static::assertSame($ok, $ok->mapErr(static function () { static::fail('mapErr ran on Ok'); }));
    }

    public function testAndThenChainsAStepThatCanFail(): void
    {
        $half = static function (int $n): Result { return ($n % 2) === 0 ? ok(intdiv($n, 2)) : err('odd'); };

        static::assertEquals(ok(21), ok(42)->andThen($half));
        static::assertEquals(err('odd'), ok(21)->andThen($half));

        $err = err('first');
        static::assertSame($err, $err->andThen($half));
    }

    public function testOrElseRecovers(): void
    {
        static::assertEquals(ok(3000), err('missing')->orElse(static function (): Ok { return ok(3000); }));
        static::assertEquals(err('still'), err('missing')->orElse(static function (): Err { return err('still'); }));

        $ok = ok(1);
        static::assertSame($ok, $ok->orElse(static function () { static::fail('orElse ran on Ok'); }));
    }

    public function testCatchRecoversOneCaseOfAnErrorFamily(): void
    {
        $badPort = new BadPort();
        $recovered = err($badPort)->catch(BadPort::class, static function (BadPort $e) use ($badPort): Ok {
            static::assertSame($badPort, $e);

            return ok(3000);
        });
        static::assertEquals(ok(3000), $recovered);

        $other = err(new InvalidJson());
        static::assertSame($other, $other->catch(BadPort::class, static function () {
            static::fail('wrong case');
        }));

        static::assertEquals(ok('any config error'), $other->catch(ConfigError::class, static function (): Ok {
            return ok('any config error');
        }));
    }

    public function testCatchRecoversAnErrorClass(): void
    {
        $notFound = new NotFound('user 7');
        $recovered = err($notFound)->catch(NotFound::class, static function (NotFound $e): Ok { return ok($e->getMessage()); });
        static::assertEquals(ok('user 7'), $recovered);

        $timeout = err(new Timeout());
        static::assertSame($timeout, $timeout->catch(NotFound::class, static function () { static::fail(
            'wrong class'
        ); }));

        $scalar = err('not an object');
        static::assertSame($scalar, $scalar->catch(NotFound::class, static function () { static::fail('scalar'); }));

        $ok = ok(1);
        static::assertSame($ok, $ok->catch(NotFound::class, static function () { static::fail('catch ran on Ok'); }));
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
        $describe = static function (Result $r): string {
            return Typed::result($r)->match(
                static function (int $v): string {
                    return "ok {$v}";
                },
                static function (string $e): string {
                    return "err {$e}";
                }
            );
        };

        static::assertSame('ok 1', $describe(ok(1)));
        static::assertSame('err x', $describe(err('x')));
    }

    public function testUnwrapFamily(): void
    {
        static::assertSame(1, ok(1)->unwrap());
        static::assertSame(1, ok(1)->expect('needed'));
        static::assertSame(1, ok(1)->unwrapOr(2));
        static::assertSame(1, ok(1)->unwrapOrElse(static function () { static::fail('unwrapOrElse ran on Ok'); }));
        static::assertSame('e', err('e')->unwrapErr());
        static::assertSame(2, err('e')->unwrapOr(2));
        static::assertSame(
            'fallback for e',
            err('e')->unwrapOrElse(static function (string $e): string { return "fallback for {$e}"; })
        );
    }

    public function testUnwrapOnErrThrowsWithTheErrorAsCause(): void
    {
        $cause = new NotFound('user 7');

        $e = Thrown::unwrapError(static function () use ($cause) { err($cause)->unwrap(); });
        static::assertSame('Called unwrap() on Err', $e->getMessage());
        static::assertSame($cause, $e->cause);
        static::assertSame($cause, $e->getPrevious());
    }

    public function testExpectOnErrThrowsWithTheGivenMessage(): void
    {
        $e = Thrown::unwrapError(static function () { err('missing')->expect('config is required'); });
        static::assertSame('config is required', $e->getMessage());
        static::assertSame('missing', $e->cause);
        static::assertNull($e->getPrevious());
    }

    public function testUnwrapErrOnOkThrowsWithTheValueAsCause(): void
    {
        $e = Thrown::unwrapError(static function () { ok(5)->unwrapErr(); });
        static::assertSame('Called unwrapErr() on Ok', $e->getMessage());
        static::assertSame(5, $e->cause);
    }

    public function testUnwrapErrorIsADefectOfThisLibrary(): void
    {
        $e = Thrown::unwrapError(static function () { return Typed::result(err('e'))->unwrap(); });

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
    }
}
