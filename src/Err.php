<?php

declare(strict_types=1);

namespace NandorDudas\Result;

use Generator;
use LogicException;
use NoDiscard;
use Override;
use UnitEnum;

/**
 * Expected failure: holds the error. Create one with `err($error)`.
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

    #[Override]
    public function isOk(): bool
    {
        return false;
    }

    #[Override]
    public function isErr(): bool
    {
        return true;
    }

    #[Override]
    #[NoDiscard]
    public function map(callable $f): Result
    {
        return $this;
    }

    #[Override]
    #[NoDiscard]
    public function mapErr(callable $f): Result
    {
        return new self($f($this->error));
    }

    #[Override]
    #[NoDiscard]
    public function andThen(callable $f): Result
    {
        return $this;
    }

    #[Override]
    #[NoDiscard]
    public function orElse(callable $f): Result
    {
        return $f($this->error);
    }

    #[Override]
    #[NoDiscard]
    public function catchTag(string|UnitEnum $tag, callable $f): Result
    {
        if ($tag instanceof UnitEnum) {
            return $this->error === $tag ? $f($tag) : $this;
        }

        if (!$this->error instanceof $tag) {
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

    #[Override]
    public function inspectErr(callable $f): static
    {
        $f($this->error);

        return $this;
    }

    #[Override]
    public function match(callable $ok, callable $err): mixed
    {
        return $err($this->error);
    }

    #[Override]
    public function unwrap(): never
    {
        throw new UnwrapError('Called unwrap() on Err', $this->error);
    }

    #[Override]
    public function expect(string $message): never
    {
        throw new UnwrapError($message, $this->error);
    }

    #[Override]
    public function unwrapErr(): mixed
    {
        return $this->error;
    }

    #[Override]
    public function unwrapOr(mixed $fallback): mixed
    {
        return $fallback;
    }

    #[Override]
    public function unwrapOrElse(callable $f): mixed
    {
        return $f($this->error);
    }

    /**
     * Hands this `Err` to `gen()`, which stops and closes the generator. Resuming it is a bug.
     */
    #[Override]
    public function bind(): Generator
    {
        yield $this;

        throw new LogicException('Result: a generator was resumed after it yielded an Err');
    }

    /**
     * @return array{ok: false, error: E}
     */
    #[Override]
    public function jsonSerialize(): array
    {
        return ['ok' => false, 'error' => $this->error];
    }
}
