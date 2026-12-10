<?php

declare(strict_types=1);

namespace Plumber\Result\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use Plumber\Result\Err;
use Plumber\Result\Ok;
use Plumber\Result\Result;
use Plumber\Result\Tests\Fixtures\ConfigError;
use Plumber\Result\Tests\Fixtures\NotFound;
use Random\Engine\Mt19937;
use Random\Randomizer;

use function Plumber\Result\all;
use function Plumber\Result\err;
use function Plumber\Result\ok;
use function Plumber\Result\partition;

/**
 * Functor and monad laws over generated values and functions (the counterpart of result-ts's
 * fast-check suite), with the generators in GeneratesResults.
 */
#[CoversClass(Ok::class)]
#[CoversClass(Err::class)]
#[CoversFunction('Plumber\Result\all')]
#[CoversFunction('Plumber\Result\partition')]
final class LawsTest extends TestCase
{
    use AssertsResults;
    use GeneratesResults;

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
            static::assertSameResult($m, $m->map(static fn(mixed $x): mixed => $x), $this->message());
        });
    }

    public function testFunctorComposition(): void
    {
        $this->forAll(function (Result $m): void {
            $f = $this->valueFunction();
            $g = $this->valueFunction();

            static::assertSameResult(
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

            static::assertSameResult($f($a), ok($a)->andThen($f), $this->message());
        });
    }

    public function testMonadRightIdentity(): void
    {
        $this->forAll(function (Result $m): void {
            static::assertSameResult($m, $m->andThen(static fn(mixed $x): Ok => ok($x)), $this->message());
        });
    }

    public function testMonadAssociativity(): void
    {
        $this->forAll(function (Result $m): void {
            $f = $this->resultFunction();
            $g = $this->resultFunction();

            static::assertSameResult(
                $m->andThen($f)->andThen($g),
                $m->andThen(static fn(mixed $x): Result => $f($x)->andThen($g)),
                $this->message(),
            );
        });
    }

    public function testMapErrIdentity(): void
    {
        $this->forAll(function (Result $m): void {
            static::assertSameResult($m, $m->mapErr(static fn(mixed $e): mixed => $e), $this->message());
        });
    }

    public function testMapErrComposition(): void
    {
        $this->forAll(function (Result $m): void {
            $f = $this->valueFunction();
            $g = $this->valueFunction();

            static::assertSameResult(
                $m->mapErr($f)->mapErr($g),
                $m->mapErr(static fn(mixed $e): mixed => $g($f($e))),
                $this->message(),
            );
        });
    }

    public function testCatchIsAnOrElseFilteredByType(): void
    {
        for ($i = 0; $i < self::RUNS; $i++) {
            $m = match ($this->random->getInt(0, 3)) {
                0 => err(new NotFound()),
                1 => err(ConfigError::BadPort),
                2 => err(ConfigError::InvalidJson),
                default => $this->anyResult(),
            };
            $type = $this->random->getInt(0, 1) === 0 ? NotFound::class : ConfigError::BadPort;
            $salt = $this->random->getInt(0, 1_000);
            $f = static fn(mixed $e): Result => ($salt % 2) === 0 ? ok($salt) : err($salt);
            $matches = static fn(mixed $e): bool => is_string($type) ? $e instanceof $type : $e === $type;

            $caught = $m->catch($type, $f);
            static::assertSameResult($m->orElse(static fn(mixed $e): Result => $matches($e)
                ? $f($e)
                : err($e)), $caught, $this->message());
            if ($m->isOk() || !$matches($m->error)) {
                static::assertSame($m, $caught, $this->message());
            }
        }
    }

    public function testSameResultIsStrict(): void
    {
        $this->expectException(ExpectationFailedException::class);

        static::assertSameResult(ok(null), ok(false));
    }

    public function testOrElseIsAndThenOnTheErrorSide(): void
    {
        $this->forAll(function (Result $m): void {
            $f = $this->resultFunction();
            $swap = static fn(Result $r): Result => $r->match(ok: err(...), err: ok(...));

            static::assertSameResult(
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

            static::assertSameResult($m->andThen(static fn(mixed $x): Result => $p($x)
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
            static::assertSame(count($results), count($values) + count($errors), $this->message());
            static::assertSame(
                $errors === [] ? $values : $errors[array_key_first($errors)],
                $all->isOk() ? $all->value : $all->error,
                $this->message(),
            );
        }
    }
}
