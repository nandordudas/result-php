# API

Namespace `Plumber\Result`. Functions: `use function Plumber\Result\{ok, err, …};`. PHP ≥ 8.5, no runtime dependencies.

## Types

- `interface Result<T, E>`: sealed (`Ok | Err`), `JsonSerializable`. Never implement it.
- `final readonly class Ok<T> implements Result<T, never>`: `public mixed $value`.
- `final readonly class Err<E> implements Result<never, E>`: `public mixed $error`.

Immutable. A method that passes a result through returns the same instance (`$this`).

`Ok` and `Err` narrow the native return types, so a narrowed result keeps its precise type:

| Method | on `Ok<T>` | on `Err<E>` |
| --- | --- | --- |
| `map` | `Ok<U>` | `static` |
| `mapErr` | `static` | `Err<F>` |
| `andThen` | `Result<U, F>` | `static` |
| `ensure` | `Result<T, F>` | `static` |
| `orElse`, `catch` | `static` | `Result<U, F>` |
| `unwrap`, `expect` | `T` | `never` |
| `unwrapErr` | `never` | `E` |

## Functions

| Signature | Behavior |
| --- | --- |
| `ok(T $value = null): Ok<T>` | Success. |
| `err(E $error): Err<E>` | Expected failure. |
| `try_catch(callable(): T $f, ?callable(Exception): E $onThrow = null): Result<T, E>` | `Ok($f())`, or `Err` of the caught `\Exception` mapped by `$onThrow` (rethrow inside it to let one through). `\Error` propagates. Without `$onThrow`, `E` is `Exception`. |
| `gen(callable(): Generator<int, Err<E>, mixed, Result<T, F>> $body): Result<T, E\|F>` | Runs the body; each `yield from $r->bind()` returns the value on `Ok` or stops `gen()` with that `Err`. The body returns a Result. Plain `yield` → `GeneratorError`. Exceptions propagate. |
| `all(iterable<K, Result<T, E>> $results): Result<array<K, T>, E>` | `Ok` of all values with their keys (`Result<list<T>, E>` for a list), or the first `Err` (stops reading there). Accepts generators; a repeated key keeps the last value. |
| `partition(iterable<K, Result<T, E>> $results): array{array<K, T>, array<K, E>}` | `[$values, $errors]`, both under the original keys. Reads every result, unlike `all()`. Accepts generators; a repeated key keeps the last entry. |
| `assert_ok(Result<T, E> $r, string $message = 'Expected Ok, got Err'): void` | Throws `UnwrapError` unless `Ok`. Afterwards `$r` is `Ok<T>`. |
| `assert_err(Result<T, E> $r, string $message = 'Expected Err, got Ok'): void` | Throws `UnwrapError` unless `Err`. Afterwards `$r` is `Err<E>`. |
| `is_result_array(mixed $value): bool` | Shape check: `['ok' => true, 'value' => …]` or `['ok' => false, 'error' => …]`. |
| `from_array(array{ok: true, value: T}\|array{ok: false, error: E} $array): Result<T, E>` | Rebuilds a result from `toArray()` or decoded JSON. Malformed shape → `Exception\InvalidArgumentException`. Payload types are not checked. |

`ok`, `err`, `try_catch`, `gen`, `all`, `partition`, `is_result_array`, `from_array` are `#[\NoDiscard]`.

## Methods of `Result<T, E>`

| Method | On `Ok` | On `Err` |
| --- | --- | --- |
| `isOk(): bool` (narrows to `Ok<T>`) | `true` | `false` |
| `isErr(): bool` (narrows to `Err<E>`) | `false` | `true` |
| `map(callable(T): U): Result<U, E>` | `Ok($f($value))` | itself |
| `mapErr(callable(E): F): Result<T, F>` | itself | `Err($f($error))` |
| `andThen(callable(T): Result<U, F>): Result<U, E\|F>` | `$f($value)` | itself |
| `ensure(callable(T): bool $predicate, callable(T): F $error): Result<T, E\|F>` | itself if `$predicate($value)`, else `Err($error($value))` | itself (neither callback runs) |
| `orElse(callable(E): Result<U, F>): Result<T\|U, F>` | itself | `$f($error)` |
| `catch(class-string<C>\|C&UnitEnum $type, callable(C): Result<U, F>): Result<T\|U, E\|F>` | itself | `$f($error)` if the error is an instance of the class (`instanceof`) or is the enum case (`===`), else itself |
| `inspect(callable(T): mixed): static` | calls `$f`, returns itself | itself |
| `inspectErr(callable(E): mixed): static` | itself | calls `$f`, returns itself |
| `match(callable(T): A $ok, callable(E): B $err): A\|B` | `$ok($value)` | `$err($error)` |
| `unwrap(): T` | value | throws `UnwrapError('Called unwrap() on Err')` |
| `expect(string $message): T` | value | throws `UnwrapError($message)` |
| `unwrapErr(): E` | throws `UnwrapError('Called unwrapErr() on Ok')` | error |
| `unwrapOr(U $default): T\|U` | value | `$default` |
| `unwrapOrElse(callable(E): U): T\|U` | value | `$f($error)` |
| `bind(): Generator<int, Err<E>, mixed, T>` | returns the value | yields itself |
| `toArray(): array` | `['ok' => true, 'value' => …]` | `['ok' => false, 'error' => …]` |
| `jsonSerialize(): array` | same as `toArray()` | same as `toArray()` |

`isOk`, `isErr`, `map`, `mapErr`, `andThen`, `ensure`, `orElse`, `catch`, `unwrapOr`, `toArray`, `jsonSerialize` are `#[\NoDiscard]`: cast to `(void)` to discard on purpose.

`toArray()` / `jsonSerialize()` keep the payload as is: a `Throwable` error encodes as `{}`, a pure enum makes `json_encode()` fail. Map them with `mapErr()` first.

## Exceptions (`Plumber\Result\Exception`)

All implement the marker interface `ResultException`.

| Class | Extends | Thrown by |
| --- | --- | --- |
| `UnwrapError` | `\Error` | `unwrap`, `expect`, `unwrapErr`, `assert_ok`, `assert_err`. `public readonly mixed $cause` is the unexpected error or value; `getPrevious()` returns it when it's a `Throwable`. The message never contains the payload; log `$cause`. |
| `GeneratorError` | `\Error` | `gen()` when the body yields anything but an `Err` (use `yield from $r->bind()`), or a generator resumed after an `Err`. |
| `InvalidArgumentException` | `\InvalidArgumentException` | `from_array()` on a malformed shape. An `\Exception`, so `try_catch()` catches it. |

## Static analysis

| | PHPStan | Mago |
| --- | --- | --- |
| `isOk()` / `isErr()` / `assert_ok()` narrowing | ✓ | ✓ |
| `instanceof Ok` / `instanceof Err` | loses `T` / `E` | `Err`'s `error` typed as `T` (wrong) |
| `gen()` closure types | inferred from the body | needs `@return Generator<…>` on the closure |
| discarded Result | error (cannot be ignored) | `unused-method-call` |

Recommended: PHPStan `level: max` with `checkImplicitMixed: true`; Mago `[analyzer] find-unused-expressions = true`.
