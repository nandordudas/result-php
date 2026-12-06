<?php

declare(strict_types=1);

namespace NandorDudas\Result;

use Generator;
use NoDiscard;
use Override;
use UnitEnum;

/**
 * Success: holds the value. Create one with `ok($value)`.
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

    #[Override]
    public function isOk(): bool
    {
        return true;
    }

    #[Override]
    public function isErr(): bool
    {
        return false;
    }

    #[Override]
    #[NoDiscard]
    public function map(callable $f): Result
    {
        return new self($f($this->value));
    }

    #[Override]
    #[NoDiscard]
    public function mapErr(callable $f): Result
    {
        return $this;
    }

    #[Override]
    #[NoDiscard]
    public function andThen(callable $f): Result
    {
        return $f($this->value);
    }

    #[Override]
    #[NoDiscard]
    public function orElse(callable $f): Result
    {
        return $this;
    }

    #[Override]
    #[NoDiscard]
    public function catchTag(string|UnitEnum $tag, callable $f): Result
    {
        return $this;
    }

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

    #[Override]
    public function match(callable $ok, callable $err): mixed
    {
        return $ok($this->value);
    }

    #[Override]
    public function unwrap(): mixed
    {
        return $this->value;
    }

    #[Override]
    public function expect(string $message): mixed
    {
        return $this->value;
    }

    #[Override]
    public function unwrapErr(): never
    {
        throw new UnwrapError('Called unwrapErr() on Ok', $this->value);
    }

    #[Override]
    public function unwrapOr(mixed $fallback): mixed
    {
        return $this->value;
    }

    #[Override]
    public function unwrapOrElse(callable $f): mixed
    {
        return $this->value;
    }

    /**
     * An `Ok` never suspends the generator: `yield from` evaluates to the value at once.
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
    public function jsonSerialize(): array
    {
        return ['ok' => true, 'value' => $this->value];
    }
}
