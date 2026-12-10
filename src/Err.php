<?php

declare(strict_types=1);

namespace Plumber\Result;

use Generator;
use NoDiscard;
use Override;
use Plumber\Result\Exception\GeneratorError;
use Plumber\Result\Exception\UnwrapError;
use UnitEnum;

/**
 * Expected failure: holds the error. Create one with `err($error)` or `new Err($error)`.
 *
 * The error is usually an enum case or a small readonly class; it does not have to be a `Throwable`.
 *
 * @template-covariant E
 *
 * @implements Result<never, E>
 */
final readonly class Err implements Result
{
    /**
     * @param E $error
     */
    public function __construct(
        public mixed $error,
    ) {}

    /**
     * @return false
     */
    #[Override]
    #[NoDiscard]
    public function isOk(): bool
    {
        return false;
    }

    /**
     * @return true
     */
    #[Override]
    #[NoDiscard]
    public function isErr(): bool
    {
        return true;
    }

    #[Override]
    #[NoDiscard]
    public function map(callable $f): static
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
    #[Override]
    #[NoDiscard]
    public function mapErr(callable $f): self
    {
        return new self($f($this->error));
    }

    #[Override]
    #[NoDiscard]
    public function andThen(callable $f): static
    {
        return $this;
    }

    #[Override]
    #[NoDiscard]
    public function ensure(callable $predicate, callable $error): static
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
    #[Override]
    #[NoDiscard]
    public function orElse(callable $f): Result
    {
        return $f($this->error);
    }

    #[Override]
    #[NoDiscard]
    public function catch(string|UnitEnum $type, callable $f): Result
    {
        if ($type instanceof UnitEnum) {
            return $this->error === $type ? $f($type) : $this;
        }

        if (!$this->error instanceof $type) {
            return $this;
        }

        // Mago narrows `E instanceof class-string<C>` to never here; PHPStan infers C.
        // @mago-expect analysis:docblock-type-contradiction
        return $f($this->error);
    }

    #[Override]
    public function inspect(callable $f): static
    {
        return $this;
    }

    /**
     * @param callable(E): mixed $f
     */
    #[Override]
    public function inspectErr(callable $f): static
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
    #[Override]
    public function match(callable $ok, callable $err): mixed
    {
        return $err($this->error);
    }

    /**
     * @throws UnwrapError always: an `Err` has no value.
     */
    #[Override]
    public function unwrap(): never
    {
        throw new UnwrapError('Called unwrap() on Err', $this->error);
    }

    /**
     * @throws UnwrapError always, with `$message`.
     */
    #[Override]
    public function expect(string $message): never
    {
        throw new UnwrapError($message, $this->error);
    }

    /**
     * @return E
     */
    #[Override]
    public function unwrapErr(): mixed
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
    #[Override]
    #[NoDiscard]
    public function unwrapOr(mixed $default): mixed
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
    #[Override]
    public function unwrapOrElse(callable $f): mixed
    {
        return $f($this->error);
    }

    /**
     * Hands this `Err` to `gen()`, which stops and destroys the generator. Resuming it is a defect.
     *
     * @return Generator<int, Err<E>, mixed, never>
     */
    #[Override]
    public function bind(): Generator
    {
        yield $this;

        throw new GeneratorError('A generator was resumed after it yielded an Err');
    }

    /**
     * @return array{ok: false, error: E}
     */
    #[Override]
    #[NoDiscard]
    public function toArray(): array
    {
        return ['ok' => false, 'error' => $this->error];
    }

    /**
     * @return array{ok: false, error: E}
     */
    #[Override]
    #[NoDiscard]
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
