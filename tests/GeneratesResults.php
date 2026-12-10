<?php

declare(strict_types=1);

namespace Plumber\Result\Tests;

use Closure;
use PHPUnit\Framework\TestCase;
use Plumber\Result\Result;
use Random\Randomizer;

use function Plumber\Result\err;
use function Plumber\Result\ok;

/**
 * Seeded generators for the property tests in LawsTest, which seeds `$random` in setUp(). The seed is
 * printed on failure; set RESULT_LAWS_SEED to replay it.
 *
 * @phpstan-require-extends TestCase
 */
trait GeneratesResults
{
    private const int RUNS = 300;

    private Randomizer $random;

    private int $seed;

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
