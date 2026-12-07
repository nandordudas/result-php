<?php

declare(strict_types=1);

namespace NandorDudas\Result;

use Generator;
use JsonSerializable;
use NandorDudas\Result\Exception\UnwrapError;

/**
 * Either a success (`Ok<T>`) or an expected failure (`Err<E>`).
 *
 * - Expected failures (invalid input, not found, insufficient funds) → return an `Err`.
 * - Defects (bugs, broken invariants) → keep throwing. Nothing in this library catches them.
 *
 * `Ok` and `Err` are the only implementations. Both are immutable, and a method that passes a
 * result through unchanged returns the same instance. They narrow the return types declared
 * here in PHPDoc (`never` where a method can only throw, `static` where it returns itself), so a
 * narrowed variant keeps its precise type for PHPStan. PHP 7.2 has no covariant return types, so
 * the native return type stays `Result`.
 *
 * @template-covariant T
 * @template-covariant E
 *
 * @psalm-inheritors Ok|Err
 */
interface Result extends JsonSerializable
{
    /**
     * @phpstan-assert-if-true Ok<T> $this
     * @phpstan-assert-if-false Err<E> $this
     */
    public function isOk(): bool;

    /**
     * @phpstan-assert-if-true Err<E> $this
     * @phpstan-assert-if-false Ok<T> $this
     */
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
    public function orElse(callable $f): Result;

    /**
     * Recover from one kind of error, like a `catch` clause: an instance of the class or
     * interface (`NotFound::class`). Any other error passes through.
     *
     * @template C of object
     * @template U
     * @template F
     *
     * @param class-string<C> $type
     * @param callable(C): Result<U, F> $f
     *
     * @return Result<T|U, E|F>
     */
    public function catch(string $type, callable $f): Result;

    /**
     * Side effect on the value (logging, metrics); returns the same instance. The callback's
     * return value is ignored, so any callable fits (`function ($user) use ($audit) { $audit->record($user); }`).
     *
     * @param callable(T): mixed $f
     *
     * @return static
     */
    public function inspect(callable $f): Result;

    /**
     * Side effect on the error; returns the same instance.
     *
     * @param callable(E): mixed $f
     *
     * @return static
     */
    public function inspectErr(callable $f): Result;

    /**
     * Handle both outcomes: `$result->match(function ($value) { … }, function ($error) { … })`.
     *
     * @template A
     * @template B
     *
     * @param callable(T): A $ok
     * @param callable(E): B $err
     *
     * @return A|B
     */
    public function match(callable $ok, callable $err);

    /**
     * The value, or throws `UnwrapError` with the error as `$cause`.
     *
     * @return T
     *
     * @throws UnwrapError
     */
    public function unwrap();

    /**
     * The value, or throws `UnwrapError($message)` with the error as `$cause`.
     *
     * @return T
     *
     * @throws UnwrapError
     */
    public function expect(string $message);

    /**
     * The error, or throws `UnwrapError` with the value as `$cause`.
     *
     * @return E
     *
     * @throws UnwrapError
     */
    public function unwrapErr();

    /**
     * The value, or `$default`.
     *
     * @template U
     *
     * @param U $default
     *
     * @return T|U
     */
    public function unwrapOr($default);

    /**
     * The value, or `$f($error)`.
     *
     * @template U
     *
     * @param callable(E): U $f
     *
     * @return T|U
     */
    public function unwrapOrElse(callable $f);

    /**
     * For `gen()`: `$value = yield from $result->bind();` evaluates to the value of an `Ok`,
     * or hands the `Err` to `gen()`, which stops the generator and returns it.
     *
     * @return Generator<int, Err<E>, mixed, T>
     */
    public function bind(): Generator;

    /**
     * Plain form for queues, caches and `json_encode()`; rebuild it with `from_array()`.
     *
     * @return array{ok: true, value: T}|array{ok: false, error: E}
     */
    public function toArray(): array;

    /**
     * Same as `toArray()`.
     *
     * @return array{ok: true, value: T}|array{ok: false, error: E}
     */
    public function jsonSerialize(): array;
}
