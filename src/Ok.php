<?php

declare(strict_types=1);

namespace NandorDudas\Result;

use Generator;
use NandorDudas\Result\Exception\UnwrapError;

/**
 * Success: holds the value. Create one with `ok($value)` or `new Ok($value)`.
 *
 * @template-covariant T
 *
 * @implements Result<T, never>
 */
final class Ok implements Result
{
    /**
     * @var T
     *
     * @readonly
     */
    public $value;

    /**
     * @param T $value
     */
    public function __construct($value)
    {
        $this->value = $value;
    }

    /**
     * @return true
     */
    public function isOk(): bool
    {
        return true;
    }

    /**
     * @return false
     */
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
    public function map(callable $f): Result
    {
        return new self($f($this->value));
    }

    /**
     * @return static
     */
    public function mapErr(callable $f): Result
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
    public function andThen(callable $f): Result
    {
        return $f($this->value);
    }

    /**
     * @return static
     */
    public function orElse(callable $f): Result
    {
        return $this;
    }

    /**
     * @return static
     */
    public function catch(string $type, callable $f): Result
    {
        return $this;
    }

    /**
     * @param callable(T): mixed $f
     *
     * @return static
     */
    public function inspect(callable $f): Result
    {
        $f($this->value);

        return $this;
    }

    /**
     * @return static
     */
    public function inspectErr(callable $f): Result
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
    public function match(callable $ok, callable $err)
    {
        return $ok($this->value);
    }

    /**
     * @return T
     */
    public function unwrap()
    {
        return $this->value;
    }

    /**
     * @return T
     */
    public function expect(string $message)
    {
        return $this->value;
    }

    /**
     * @throws UnwrapError always: an `Ok` has no error.
     *
     * @return never
     */
    public function unwrapErr()
    {
        throw new UnwrapError('Called unwrapErr() on Ok', $this->value);
    }

    /**
     * @return T
     */
    public function unwrapOr($default)
    {
        return $this->value;
    }

    /**
     * @return T
     */
    public function unwrapOrElse(callable $f)
    {
        return $this->value;
    }

    /**
     * Never suspends: `yield from` evaluates to the value at once.
     *
     * @return Generator<int, Err<never>, mixed, T>
     */
    public function bind(): Generator
    {
        yield from [];

        return $this->value;
    }

    /**
     * @return array{ok: true, value: T}
     */
    public function toArray(): array
    {
        return ['ok' => true, 'value' => $this->value];
    }

    /**
     * @return array{ok: true, value: T}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
