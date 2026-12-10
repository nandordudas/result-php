<?php

declare(strict_types=1);

namespace Plumber\Result;

use Generator;
use JsonSerializable;
use NoDiscard;
use Override;
use Plumber\Result\Exception\UnwrapError;
use UnitEnum;

/**
 * Either a success (`Ok<T>`) or an expected failure (`Err<E>`).
 *
 * - Expected failures (invalid input, not found, insufficient funds) → return an `Err`.
 * - Defects (bugs, broken invariants) → keep throwing. Nothing in this library catches them.
 *
 * `Ok` and `Err` are the only implementations. Both are immutable, and a method that passes a
 * result through unchanged returns the same instance. They narrow the return types declared
 * here (`never` where a method can only throw, `static` where it returns itself), so a narrowed
 * variant keeps its precise type.
 *
 * @template-covariant T
 * @template-covariant E
 *
 * @phpstan-sealed Ok|Err
 * @psalm-inheritors Ok|Err
 */
interface Result extends JsonSerializable
{
    /**
     * @phpstan-assert-if-true Ok<T> $this
     * @phpstan-assert-if-false Err<E> $this
     */
    #[NoDiscard]
    public function isOk(): bool;

    /**
     * @phpstan-assert-if-true Err<E> $this
     * @phpstan-assert-if-false Ok<T> $this
     */
    #[NoDiscard]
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
    public function map(callable $f): self;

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
    public function mapErr(callable $f): self;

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
    public function andThen(callable $f): self;

    /**
     * Keep the value only if it passes a check: `Err($error($value))` when `$predicate` returns
     * `false`. An `Err` skips both callbacks.
     *
     * @template F
     *
     * @param callable(T): bool $predicate
     * @param callable(T): F $error
     *
     * @return Result<T, E|F>
     */
    #[NoDiscard]
    public function ensure(callable $predicate, callable $error): self;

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
    public function orElse(callable $f): self;

    /**
     * Recover from one kind of error, like a `catch` clause: an instance of a class
     * (`NotFound::class`) or one enum case (`ConfigError::BadPort`). Any other error passes through.
     * `E` is not narrowed: the result keeps `E` even when `$type` covers all of it, and a `$type`
     * that can never occur in `E` is accepted (its handler then never runs).
     *
     * @template C of object
     * @template U
     * @template F
     *
     * @param class-string<C>|(C&UnitEnum) $type
     * @param callable(C): Result<U, F> $f
     *
     * @return Result<T|U, E|F>
     */
    #[NoDiscard]
    public function catch(string|UnitEnum $type, callable $f): self;

    /**
     * Side effect on the value (logging, metrics); returns the same instance. The callback's
     * return value is ignored, so any callable fits (`fn ($user) => $audit->record($user)`).
     *
     * @param callable(T): mixed $f
     */
    public function inspect(callable $f): static;

    /**
     * Side effect on the error; returns the same instance.
     *
     * @param callable(E): mixed $f
     */
    public function inspectErr(callable $f): static;

    /**
     * Handle both outcomes: `$result->match(ok: fn ($value) => …, err: fn ($error) => …)`.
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
     * The value, or `$default`.
     *
     * @template U
     *
     * @param U $default
     *
     * @return T|U
     */
    #[NoDiscard]
    public function unwrapOr(mixed $default): mixed;

    /**
     * The value, or `$f($error)`.
     *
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
     * Plain form for queues, caches and `json_encode()`; rebuild it with `from_array()`.
     * The payload is kept as is: a `Throwable` error encodes as `{}` and a pure enum makes
     * `json_encode()` fail, so map such errors with `mapErr()` before crossing a boundary.
     *
     * @return array{ok: true, value: T}|array{ok: false, error: E}
     */
    #[NoDiscard]
    public function toArray(): array;

    /**
     * Same as `toArray()`.
     *
     * @return array{ok: true, value: T}|array{ok: false, error: E}
     */
    #[Override]
    #[NoDiscard]
    public function jsonSerialize(): array;
}
