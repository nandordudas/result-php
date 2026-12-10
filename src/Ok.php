<?php

declare(strict_types=1);

namespace Plumber\Result;

use Generator;
use NoDiscard;
use Override;
use Plumber\Result\Exception\UnwrapError;
use UnitEnum;

/**
 * Success: holds the value. Create one with `ok($value)` or `new Ok($value)`.
 *
 * @template-covariant T
 *
 * @implements Result<T, never>
 */
final readonly class Ok implements Result
{
    /**
     * @param T $value
     */
    public function __construct(
        public mixed $value,
    ) {}

    /**
     * @return true
     */
    #[Override]
    #[NoDiscard]
    public function isOk(): bool
    {
        return true;
    }

    /**
     * @return false
     */
    #[Override]
    #[NoDiscard]
    public function isErr(): bool
    {
        return false;
    }

    /**
     * @template U
     *
     * @param callable(T): U $f
     *
     * @return Ok<U>
     */
    #[Override]
    #[NoDiscard]
    public function map(callable $f): self
    {
        return new self($f($this->value));
    }

    #[Override]
    #[NoDiscard]
    public function mapErr(callable $f): static
    {
        return $this;
    }

    /**
     * @template U
     * @template F
     *
     * @param callable(T): Result<U, F> $f
     *
     * @return Result<U, F>
     */
    #[Override]
    #[NoDiscard]
    public function andThen(callable $f): Result
    {
        return $f($this->value);
    }

    /**
     * @template F
     *
     * @param callable(T): bool $predicate
     * @param callable(T): F $error
     *
     * @return Result<T, F>
     */
    #[Override]
    #[NoDiscard]
    public function ensure(callable $predicate, callable $error): Result
    {
        return $predicate($this->value) ? $this : new Err($error($this->value));
    }

    #[Override]
    #[NoDiscard]
    public function orElse(callable $f): static
    {
        return $this;
    }

    #[Override]
    #[NoDiscard]
    public function catch(string|UnitEnum $type, callable $f): static
    {
        return $this;
    }

    /**
     * @param callable(T): mixed $f
     */
    #[Override]
    public function inspect(callable $f): static
    {
        $f($this->value);

        return $this;
    }

    #[Override]
    public function inspectErr(callable $f): static
    {
        return $this;
    }

    /**
     * @template A
     *
     * @param callable(T): A $ok
     *
     * @return A
     */
    #[Override]
    public function match(callable $ok, callable $err): mixed
    {
        return $ok($this->value);
    }

    /**
     * @return T
     */
    #[Override]
    public function unwrap(): mixed
    {
        return $this->value;
    }

    /**
     * @return T
     */
    #[Override]
    public function expect(string $message): mixed
    {
        return $this->value;
    }

    /**
     * @throws UnwrapError always: an `Ok` has no error.
     */
    #[Override]
    public function unwrapErr(): never
    {
        throw new UnwrapError('Called unwrapErr() on Ok', $this->value);
    }

    /**
     * @return T
     */
    #[Override]
    #[NoDiscard]
    public function unwrapOr(mixed $default): mixed
    {
        return $this->value;
    }

    /**
     * @return T
     */
    #[Override]
    public function unwrapOrElse(callable $f): mixed
    {
        return $this->value;
    }

    /**
     * Never suspends: `yield from` evaluates to the value at once.
     *
     * @return Generator<int, Err<never>, mixed, T>
     */
    #[Override]
    public function bind(): Generator
    {
        yield from [];

        return $this->value;
    }

    /**
     * @return array{ok: true, value: T}
     */
    #[Override]
    #[NoDiscard]
    public function toArray(): array
    {
        return ['ok' => true, 'value' => $this->value];
    }

    /**
     * @return array{ok: true, value: T}
     */
    #[Override]
    #[NoDiscard]
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
