<?php

declare(strict_types=1);

namespace NandorDudas\Result\Tests;

use Closure;
use NandorDudas\Result\Err;
use NandorDudas\Result\Ok;
use NandorDudas\Result\Result;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

use function NandorDudas\Result\all;
use function NandorDudas\Result\err;
use function NandorDudas\Result\ok;
use function NandorDudas\Result\partition;

/**
 * Functor and monad laws over generated values and functions (the counterpart of result-ts's
 * fast-check suite). The seed is printed on failure; set RESULT_LAWS_SEED to replay it.
 */
#[CoversClass(Ok::class)]
#[CoversClass(Err::class)]
#[CoversFunction('NandorDudas\Result\all')]
#[CoversFunction('NandorDudas\Result\partition')]
final class LawsTest extends TestCase
{
    private const int RUNS = 300;

    private Randomizer $random;

    private int $seed;

    #[\Override]
    protected function setUp(): void
    {
        $env = getenv('RESULT_LAWS_SEED');
        $this->seed = is_string($env) && $env !== '' ? (int) $env : random_int(0, PHP_INT_MAX);
        $this->random = new Randomizer(new Mt19937($this->seed));
    }

    public function testFunctorIdentity(): void
    {
        $this->forAll(function (Result $m): void {
            static::assertEquals($m, $m->map(static fn(mixed $x): mixed => $x), $this->message());
        });
    }

    public function testFunctorComposition(): void
    {
        $this->forAll(function (Result $m): void {
            $f = $this->valueFunction();
            $g = $this->valueFunction();

            static::assertEquals(
                $m->map($f)->map($g),
                $m->map(static fn(mixed $x): mixed => $g($f($x))),
                $this->message(),
            );
        });
    }

    public function testMonadLeftIdentity(): void
    {
        $this->forAll(function (): void {
            // @mago-expect analysis:mixed-assignment
            $a = $this->value();
            $f = $this->resultFunction();

            static::assertEquals($f($a), ok($a)->andThen($f), $this->message());
        });
    }

    public function testMonadRightIdentity(): void
    {
        $this->forAll(function (Result $m): void {
            static::assertEquals($m, $m->andThen(static fn(mixed $x): Ok => ok($x)), $this->message());
        });
    }

    public function testMonadAssociativity(): void
    {
        $this->forAll(function (Result $m): void {
            $f = $this->resultFunction();
            $g = $this->resultFunction();

            static::assertEquals(
                $m->andThen($f)->andThen($g),
                $m->andThen(static fn(mixed $x): Result => $f($x)->andThen($g)),
                $this->message(),
            );
        });
    }

    public function testOrElseIsAndThenOnTheErrorSide(): void
    {
        $this->forAll(function (Result $m): void {
            $f = $this->resultFunction();
            $swap = static fn(Result $r): Result => $r->match(ok: err(...), err: ok(...));

            static::assertEquals(
                $swap($swap($m)->andThen($f)),
                $m->orElse(static fn(mixed $e): Result => $swap($f($e))),
                $this->message(),
            );
        });
    }

    public function testEnsureWithAPassingPredicateIsIdentity(): void
    {
        $this->forAll(function (Result $m): void {
            $f = $this->valueFunction();

            static::assertSame($m, $m->ensure(static fn(): bool => true, $f), $this->message());
        });
    }

    public function testEnsureIsAndThenWithAPredicate(): void
    {
        $this->forAll(function (Result $m): void {
            $p = $this->predicate();
            $f = $this->valueFunction();

            static::assertEquals($m->andThen(static fn(mixed $x): Result => $p($x)
                ? ok($x)
                : err($f($x))), $m->ensure($p, $f), $this->message());
        });
    }

    public function testPartitionAgreesWithAll(): void
    {
        for ($i = 0; $i < self::RUNS; $i++) {
            $results = [];
            for ($n = $this->random->getInt(0, 5); $n > 0; $n--) {
                $results[] = $this->anyResult();
            }

            [$values, $errors] = partition($results);
            $all = all($results);

            static::assertSame($errors === [], $all->isOk(), $this->message());
            static::assertSame(
                $errors === [] ? $values : $errors[array_key_first($errors)],
                $all->isOk() ? $all->value : $all->error,
                $this->message(),
            );
        }
    }

    /**
     * @param Closure(Result<mixed, mixed>): void $property
     */
    private function forAll(Closure $property): void
    {
        for ($i = 0; $i < self::RUNS; $i++) {
            $property($this->anyResult());
        }
    }

    /**
     * @return Result<mixed, mixed>
     */
    private function anyResult(): Result
    {
        return $this->random->getInt(0, 1) === 0 ? ok($this->value()) : err($this->value());
    }

    private function value(): mixed
    {
        return match ($this->random->getInt(0, 4)) {
            0 => $this->random->getInt(-1_000, 1_000),
            1 => bin2hex($this->random->getBytes($this->random->getInt(1, 4))),
            2 => null,
            3 => $this->random->getInt(0, 1) === 1,
            default => [$this->random->getInt(0, 9), 'k' => $this->random->getInt(0, 9)],
        };
    }

    /**
     * @return Closure(mixed): mixed
     */
    private function valueFunction(): Closure
    {
        $salt = $this->random->getInt(0, 1_000);

        return match ($this->random->getInt(0, 2)) {
            0 => static fn(mixed $x): string => $salt . '|' . json_encode($x, JSON_THROW_ON_ERROR),
            1 => static fn(mixed $x): string => $salt . ':' . serialize($x),
            default => static fn(): int => $salt,
        };
    }

    /**
     * @return Closure(mixed): Result<mixed, mixed>
     */
    private function resultFunction(): Closure
    {
        $f = $this->valueFunction();
        $failsOn = $this->random->getInt(0, 2);

        return static fn(mixed $x): Result => (crc32(serialize($x)) % 3) === $failsOn ? err($f($x)) : ok($f($x));
    }

    /**
     * @return Closure(mixed): bool
     */
    private function predicate(): Closure
    {
        $passesOn = $this->random->getInt(0, 2);

        return static fn(mixed $x): bool => (crc32(serialize($x)) % 3) !== $passesOn;
    }

    private function message(): string
    {
        return "law failed; replay with RESULT_LAWS_SEED={$this->seed}";
    }
}
