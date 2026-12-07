<?php

declare(strict_types=1);

namespace NandorDudas\Result;

use Generator;
use NandorDudas\Result\Exception\GeneratorError;
use NandorDudas\Result\Exception\UnwrapError;

/**
 * Expected failure: holds the error. Create one with `err($error)` or `new Err($error)`.
 *
 * The error is usually a small final class (one per kind of failure); it does not have to be a `Throwable`.
 *
 * @template-covariant E
 *
 * @implements Result<never, E>
 */
final class Err implements Result
{
    /**
     * @var E
     *
     * @readonly
     */
    public $error;

    /**
     * @param E $error
     */
    public function __construct($error)
    {
        $this->error = $error;
    }

    /**
     * @return false
     */
    public function isOk(): bool
    {
        return false;
    }

    /**
     * @return true
     */
    public function isErr(): bool
    {
        return true;
    }

    /**
     * @return static
     */
    public function map(callable $f): Result
    {
        return $this;
    }

    /**
     * @template F
     *
     * @param callable(E): F $f
     *
     * @return Err<F>
     */
    public function mapErr(callable $f): Result
    {
        return new self($f($this->error));
    }

    /**
     * @return static
     */
    public function andThen(callable $f): Result
    {
        return $this;
    }

    /**
     * @template U
     * @template F
     *
     * @param callable(E): Result<U, F> $f
     *
     * @return Result<U, F>
     */
    public function orElse(callable $f): Result
    {
        return $f($this->error);
    }

    public function catch(string $type, callable $f): Result
    {
        return $this->error instanceof $type ? $f($this->error) : $this;
    }

    /**
     * @return static
     */
    public function inspect(callable $f): Result
    {
        return $this;
    }

    /**
     * @param callable(E): mixed $f
     *
     * @return static
     */
    public function inspectErr(callable $f): Result
    {
        $f($this->error);

        return $this;
    }

    /**
     * @template B
     *
     * @param callable(E): B $err
     *
     * @return B
     */
    public function match(callable $ok, callable $err)
    {
        return $err($this->error);
    }

    /**
     * @throws UnwrapError always: an `Err` has no value.
     *
     * @return never
     */
    public function unwrap()
    {
        throw new UnwrapError('Called unwrap() on Err', $this->error);
    }

    /**
     * @throws UnwrapError always, with `$message`.
     *
     * @return never
     */
    public function expect(string $message)
    {
        throw new UnwrapError($message, $this->error);
    }

    /**
     * @return E
     */
    public function unwrapErr()
    {
        return $this->error;
    }

    /**
     * @template U
     *
     * @param U $default
     *
     * @return U
     */
    public function unwrapOr($default)
    {
        return $default;
    }

    /**
     * @template U
     *
     * @param callable(E): U $f
     *
     * @return U
     */
    public function unwrapOrElse(callable $f)
    {
        return $f($this->error);
    }

    /**
     * Hands this `Err` to `gen()`, which stops and destroys the generator. Resuming it is a defect.
     *
     * @return Generator<int, Err<E>, mixed, never>
     */
    public function bind(): Generator
    {
        yield $this;

        throw new GeneratorError('A generator was resumed after it yielded an Err');
    }

    /**
     * @return array{ok: false, error: E}
     */
    public function toArray(): array
    {
        return ['ok' => false, 'error' => $this->error];
    }

    /**
     * @return array{ok: false, error: E}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
