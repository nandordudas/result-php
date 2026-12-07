<?php

declare(strict_types=1);

namespace NandorDudas\Result\Tests;

use Closure;
use NandorDudas\Result\Ok;
use NandorDudas\Result\Result;
use PHPUnit\Framework\TestCase;

use function NandorDudas\Result\err;
use function NandorDudas\Result\ok;

/**
 * Functor and monad laws over generated values and functions (the counterpart of result-ts's
 * fast-check suite). The seed is printed on failure; set RESULT_LAWS_SEED to replay it.
 *
 * @covers \NandorDudas\Result\Ok::<public>
 * @covers \NandorDudas\Result\Err::<public>
 */
final class LawsTest extends TestCase
{
    private const RUNS = 300;

    /**
     * @var int
     */
    private $seed;

    protected function setUp(): void
    {
        $env = getenv('RESULT_LAWS_SEED');
        $this->seed = is_string($env) && $env !== '' ? (int) $env : random_int(0, mt_getrandmax());
        mt_srand($this->seed);
    }

    public function testFunctorIdentity(): void
    {
        $this->forAll(function (Result $m): void {
            static::assertEquals($m, $m->map(static function ($x) {
                return $x;
            }), $this->message());
        });
    }

    public function testFunctorComposition(): void
    {
        $this->forAll(function (Result $m): void {
            $f = $this->valueFunction();
            $g = $this->valueFunction();

            static::assertEquals(
                $m->map($f)->map($g),
                $m->map(static function ($x) use ($g, $f) {
                    return $g($f($x));
                }),
                $this->message()
            );
        });
    }

    public function testMonadLeftIdentity(): void
    {
        $this->forAll(function (): void {
            $a = $this->value();
            $f = $this->resultFunction();

            static::assertEquals($f($a), ok($a)->andThen($f), $this->message());
        });
    }

    public function testMonadRightIdentity(): void
    {
        $this->forAll(function (Result $m): void {
            static::assertEquals($m, $m->andThen(static function ($x): Ok {
                return ok($x);
            }), $this->message());
        });
    }

    public function testMonadAssociativity(): void
    {
        $this->forAll(function (Result $m): void {
            $f = $this->resultFunction();
            $g = $this->resultFunction();

            static::assertEquals(
                $m->andThen($f)->andThen($g),
                $m->andThen(static function ($x) use ($f, $g): Result {
                    return $f($x)->andThen($g);
                }),
                $this->message()
            );
        });
    }

    public function testOrElseIsAndThenOnTheErrorSide(): void
    {
        $this->forAll(function (Result $m): void {
            $f = $this->resultFunction();
            $swap = static function (Result $r): Result {
                return $r->match('NandorDudas\Result\err', 'NandorDudas\Result\ok');
            };

            static::assertEquals(
                $swap($swap($m)->andThen($f)),
                $m->orElse(static function ($e) use ($swap, $f): Result {
                    return $swap($f($e));
                }),
                $this->message()
            );
        });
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
        return mt_rand(0, 1) === 0 ? ok($this->value()) : err($this->value());
    }

    /**
     * @return mixed
     */
    private function value()
    {
        switch (mt_rand(0, 4)) {
            case 0:
                return mt_rand(-1000, 1000);
            case 1:
                return substr(md5((string) mt_rand()), 0, mt_rand(2, 8));
            case 2:
                return null;
            case 3:
                return mt_rand(0, 1) === 1;
            default:
                return [mt_rand(0, 9), 'k' => mt_rand(0, 9)];
        }
    }

    /**
     * @return Closure(mixed): mixed
     */
    private function valueFunction(): Closure
    {
        $salt = mt_rand(0, 1000);

        switch (mt_rand(0, 2)) {
            case 0:
                return static function ($x) use ($salt): string {
                    return $salt . '|' . (string) json_encode($x);
                };
            case 1:
                return static function ($x) use ($salt): string {
                    return $salt . ':' . serialize($x);
                };
            default:
                return static function () use ($salt): int {
                    return $salt;
                };
        }
    }

    /**
     * @return Closure(mixed): Result<mixed, mixed>
     */
    private function resultFunction(): Closure
    {
        $f = $this->valueFunction();
        $failsOn = mt_rand(0, 2);

        return static function ($x) use ($failsOn, $f): Result {
            return (crc32(serialize($x)) % 3) === $failsOn ? err($f($x)) : ok($f($x));
        };
    }

    private function message(): string
    {
        return "law failed; replay with RESULT_LAWS_SEED={$this->seed}";
    }
}
