<?php

declare(strict_types=1);

namespace Plumber\Result\Tests;

use ArrayIterator;
use Error;
use Generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\TestCase;
use Plumber\Result\Err;
use Plumber\Result\Ok;
use Plumber\Result\Result;

use function Plumber\Result\all;
use function Plumber\Result\err;
use function Plumber\Result\ok;
use function Plumber\Result\partition;

#[CoversClass(Ok::class)]
#[CoversClass(Err::class)]
#[CoversFunction('Plumber\Result\all')]
#[CoversFunction('Plumber\Result\partition')]
final class CollectionsTest extends TestCase
{
    use AssertsResults;

    public function testAllCollectsValuesAndKeepsKeys(): void
    {
        static::assertSameResult(ok([1, 2]), all([ok(1), ok(2)]));
        static::assertSameResult(ok(['a' => 1, 'b' => 2]), all(['a' => ok(1), 'b' => ok(2)]));
        static::assertSameResult(ok([]), all(self::noResults()));
        static::assertSameResult(ok([5]), all(new ArrayIterator([ok(5)])));
    }

    public function testAllReturnsTheFirstErr(): void
    {
        $first = err('first');

        static::assertSame($first, all([ok(1), $first, err('second')]));
    }

    public function testAllStopsReadingAtTheFirstErr(): void
    {
        $read = [];

        static::assertSameResult(err('stop'), all(self::recordReads($read)));
        static::assertSame([0, 1], $read);
    }

    public function testPartitionSplitsValuesAndErrorsUnderTheirKeys(): void
    {
        static::assertSame([[1, 2], []], partition([ok(1), ok(2)]));
        static::assertSame([[0 => 1, 2 => 3], [1 => 'a']], partition([ok(1), err('a'), ok(3)]));
        static::assertSame(
            [['email' => 'x@y.z'], ['age' => 'too young', 'name' => 'empty']],
            partition(['email' => ok('x@y.z'), 'age' => err('too young'), 'name' => err('empty')]),
        );
        static::assertSame([[], []], partition(self::noResults()));
        static::assertSame([[5], []], partition(new ArrayIterator([ok(5)])));
    }

    public function testPartitionReadsEveryResult(): void
    {
        $read = [];

        static::assertSame([[0 => 1, 2 => 3], [1 => 'stop']], partition(self::recordReads($read)));
        static::assertSame([0, 1, 2], $read);
    }

    public function testARepeatedGeneratorKeyKeepsTheLastValue(): void
    {
        static::assertSameResult(ok([0 => 3, 1 => 2]), all(self::repeatedKeys(ok(1), ok(2), ok(3))));
        static::assertSame([[], [0 => 'c', 1 => 'b']], partition(self::repeatedKeys(err('a'), err('b'), err('c'))));
    }

    public function testAllRejectsAnItemThatIsNotAResult(): void
    {
        $this->expectException(Error::class);

        // Deliberate misuse: the analyzers reject a non-Result item, so the check is at runtime.
        // @mago-expect analysis:possibly-invalid-argument
        /** @phpstan-ignore argument.type (deliberate misuse) */
        (void) all([1]);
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
     * Repeats key 0, as a second `yield from` of a list would.
     *
     * @param Result<int, string> $first
     * @param Result<int, string> $second
     * @param Result<int, string> $third
     *
     * @return Generator<int, Result<int, string>>
     */
    private static function repeatedKeys(Result $first, Result $second, Result $third): Generator
    {
        yield from [$first, $second];
        yield 0 => $third;
    }

    /**
     * @return list<Result<int, string>>
     */
    private static function noResults(): array
    {
        return [];
    }
}
