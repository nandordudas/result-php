<?php

declare(strict_types=1);

namespace NandorDudas\Result;

use Generator;
use JsonSerializable;
use NoDiscard;
use Override;
use UnitEnum;

/**
 * A value that is either a success (`Ok<T>`) or an expected failure (`Err<E>`).
 *
 * - Expected failures (validation, not found, network) → return an `Err`.
 * - Defects (bugs, broken invariants) → keep throwing. Nothing here catches them.
 *
 * `Ok` and `Err` are the only implementations and are immutable: a method that passes a
 * result through unchanged returns the same instance.
 *
 * @template-covariant T
 * @template-covariant E
 *
 * @phpstan-sealed Ok|Err
 * @psalm-inheritors Ok|Err
 */
interface Result extends JsonSerializable
{
    /** @phpstan-assert-if-true Ok<T> $this */
    public function isOk(): bool;

    /** @phpstan-assert-if-true Err<E> $this */
    public function isErr(): bool;

    /**
     * Transform the value; an `Err` passes through.
     *
     * @template U
     *
     * @param callable(T): U $f
     *
     * @return Result<U, E>
     */
    #[NoDiscard]
    public function map(callable $f): Result;

    /**
     * Transform the error; an `Ok` passes through.
     *
     * @template F
     *
     * @param callable(E): F $f
     *
     * @return Result<T, F>
     */
    #[NoDiscard]
    public function mapErr(callable $f): Result;

    /**
     * Chain a step that can fail too; an `Err` skips it.
     *
     * @template U
     * @template F
     *
     * @param callable(T): Result<U, F> $f
     *
     * @return Result<U, E|F>
     */
    #[NoDiscard]
    public function andThen(callable $f): Result;

    /**
     * Recover from an `Err` with another step; an `Ok` passes through.
     *
     * @template U
     * @template F
     *
     * @param callable(E): Result<U, F> $f
     *
     * @return Result<T|U, F>
     */
    #[NoDiscard]
    public function orElse(callable $f): Result;

    /**
     * Recover one kind of error: an instance of a class (`NotFound::class`) or one enum case
     * (`ConfigError::BadPort`). Any other error passes through.
     *
     * @template C of object
     * @template U
     * @template F
     *
     * @param class-string<C>|(C&UnitEnum) $tag
     * @param callable(C): Result<U, F> $f
     *
     * @return Result<T|U, E|F>
     */
    #[NoDiscard]
    public function catchTag(string|UnitEnum $tag, callable $f): Result;

    /**
     * Side effect on the value (logging, metrics); returns the same instance.
     *
     * @param callable(T): mixed $f
     *
     * @return $this
     */
    public function inspect(callable $f): static;

    /**
     * Side effect on the error; returns the same instance.
     *
     * @param callable(E): mixed $f
     *
     * @return $this
     */
    public function inspectErr(callable $f): static;

    /**
     * Handle both outcomes: `$result->match(ok: fn ($v) => …, err: fn ($e) => …)`.
     *
     * @template A
     * @template B
     *
     * @param callable(T): A $ok
     * @param callable(E): B $err
     *
     * @return A|B
     */
    public function match(callable $ok, callable $err): mixed;

    /**
     * The value, or throws `UnwrapError` with the error as `$cause`.
     *
     * @return T
     *
     * @throws UnwrapError
     */
    public function unwrap(): mixed;

    /**
     * The value, or throws `UnwrapError($message)` with the error as `$cause`.
     *
     * @return T
     *
     * @throws UnwrapError
     */
    public function expect(string $message): mixed;

    /**
     * The error, or throws `UnwrapError` with the value as `$cause`.
     *
     * @return E
     *
     * @throws UnwrapError
     */
    public function unwrapErr(): mixed;

    /**
     * @template U
     *
     * @param U $fallback
     *
     * @return T|U
     */
    public function unwrapOr(mixed $fallback): mixed;

    /**
     * @template U
     *
     * @param callable(E): U $f
     *
     * @return T|U
     */
    public function unwrapOrElse(callable $f): mixed;

    /**
     * For `gen()`: `$value = yield from $result->bind();` evaluates to the value of an `Ok`,
     * or hands the `Err` to `gen()`, which stops the generator and returns it.
     *
     * @return Generator<int, Err<E>, mixed, T>
     */
    public function bind(): Generator;

    /**
     * Plain form for `json_encode()`, queues and caches; rebuild it with `from_json()`.
     *
     * @return array{ok: true, value: T}|array{ok: false, error: E}
     */
    #[Override]
    public function jsonSerialize(): array;
}
