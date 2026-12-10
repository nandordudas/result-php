<?php

declare(strict_types=1);

namespace Plumber\Result\Tests;

use Generator;
use JsonException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\TestCase;
use Plumber\Result\Err;
use Plumber\Result\Exception\GeneratorError;
use Plumber\Result\Ok;

use function Plumber\Result\err;
use function Plumber\Result\gen;
use function Plumber\Result\ok;

#[CoversFunction('Plumber\Result\gen')]
#[CoversClass(Ok::class)]
#[CoversClass(Err::class)]
final class GenTest extends TestCase
{
    use AssertsResults;

    public function testGenUnwrapsEveryOk(): void
    {
        $result = gen(
            /** @return Generator<int, Err<never>, mixed, Ok<int>> */ static function (): Generator {
                $a = yield from ok(20)->bind();
                $b = yield from ok(22)->bind();

                return ok($a + $b);
            },
        );

        static::assertSameResult(ok(42), $result);
    }

    public function testGenStopsAtTheFirstErr(): void
    {
        $reached = false;
        $result = gen(
            /** @return Generator<int, Err<string>, mixed, Ok<int>> */ static function () use (&$reached): Generator {
                yield from ok(1)->bind();
                yield from Typed::result(err('first'))->bind();
                $reached = true;

                return ok(0);
            },
        );

        static::assertSameResult(err('first'), $result);
        static::assertFalse($reached);
    }

    public function testGenReturnsTheBodyResultWhenNothingFails(): void
    {
        $result = gen(static function (): Generator {
            $n = yield from Typed::result(ok(1))->bind();

            return err("failed after {$n}");
        });

        static::assertSameResult(err('failed after 1'), $result);
    }

    public function testGenRunsFinallyBeforeReturning(): void
    {
        $log = [];
        $result = gen(
            /** @return Generator<int, Err<string>, mixed, Ok<string>> */ static function () use (&$log): Generator {
                try {
                    $log[] = 'open';
                    yield from Typed::result(err('fail'))->bind();

                    return ok('not reached');
                } finally {
                    $log[] = 'close';
                }
            },
        );
        $log[] = 'returned';

        static::assertSameResult(err('fail'), $result);
        static::assertSame(['open', 'close', 'returned'], $log);
    }

    public function testGenDoesNotCatchExceptions(): void
    {
        $this->expectException(JsonException::class);

        (void) gen(static function (): Generator {
            $text = yield from ok('{oops')->bind();

            return ok(json_decode($text, flags: JSON_THROW_ON_ERROR));
        });
    }

    public function testGenRejectsAPlainYield(): void
    {
        $this->expectException(GeneratorError::class);
        $this->expectExceptionMessageIs('gen(): yield only through yield from $result->bind()');

        /** @phpstan-ignore argument.type, argument.templateType (deliberate misuse) */
        (void) gen(static function (): Generator {
            yield ok(1);

            return ok(2);
        });
    }

    public function testGenAcceptsABareYieldOfAnErr(): void
    {
        // Tolerated, though `yield from $result->bind()` is the intended form.
        $result = gen(static function (): Generator {
            yield err('bare');

            return ok(1);
        });

        static::assertSameResult(err('bare'), $result);
    }

    public function testResumingAfterAnErrIsADefect(): void
    {
        $generator = err('e')->bind();
        static::assertSameResult(err('e'), $generator->current());

        $this->expectException(GeneratorError::class);
        $generator->next();
    }
}
