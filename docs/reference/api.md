# API reference

Namespace `NandorDudas\Result`. Import the functions with `use function NandorDudas\Result\{ok, err, …};`.

## Types

### `interface Result<T, E>` (sealed: `Ok | Err`)

Implemented only by `Ok` and `Err`. Both are `final readonly` and immutable. A method that passes a result through unchanged returns the same instance. Extends `JsonSerializable`.

### `final readonly class Ok<T> implements Result<T, never>`

`public mixed $value`.

### `final readonly class Err<E> implements Result<never, E>`

`public mixed $error`.

### `final class UnwrapError extends \Error`

Thrown by `unwrap`, `expect`, `unwrapErr`, `assert_ok` and `assert_err`. `public readonly mixed $cause` holds the unexpected error or value. When it's a `Throwable`, it's also `getPrevious()`.

## Functions

| Signature | Description |
| --- | --- |
| `ok(T $value = null): Ok<T>` | Success. |
| `err(E $error): Err<E>` | Expected failure. |
| `try_catch(callable(): T $f, ?callable(Exception): E $onThrow = null): Result<T, E>` | `Ok($f())`, or `Err` of the caught `\Exception` (mapped by `$onThrow`). An `\Error` propagates. Without `$onThrow`, `E` is `Exception`. |
| `gen(callable(): Generator<int, Err<E>, mixed, Result<T, F>> $body): Result<T, E\|F>` | Do-notation with `yield from $r->bind()`. See [Generators](../guide/generators.md). |
| `all(iterable<K, Result<T, E>> $results): Result<array<K, T>, E>` | The first `Err`, or `Ok` of all values with their keys. Stops at the first `Err`. |
| `assert_ok(Result<T, E> $r, string $message = 'Expected Ok, got Err'): void` | Throws `UnwrapError` unless `Ok`. Afterwards `$r` is `Ok<T>`. |
| `assert_err(Result<T, E> $r, string $message = 'Expected Err, got Ok'): void` | Throws `UnwrapError` unless `Err`. Afterwards `$r` is `Err<E>`. |
| `is_result_json(mixed $value): bool` | Shape check: `['ok' => true, 'value' => …]` or `['ok' => false, 'error' => …]`. |
| `from_json(array{ok: true, value: T}\|array{ok: false, error: E} $json): Result<T, E>` | Rebuilds a result. Throws `InvalidArgumentException` on a malformed shape. |

`ok`, `err`, `try_catch`, `gen`, `all` and `from_json` are `#[\NoDiscard]`.

## Methods of `Result<T, E>`

| Method | On `Ok` | On `Err` |
| --- | --- | --- |
| `isOk(): bool` (narrows to `Ok<T>`) | `true` | `false` |
| `isErr(): bool` (narrows to `Err<E>`) | `false` | `true` |
| `map(callable(T): U): Result<U, E>` | `Ok($f($value))` | itself |
| `mapErr(callable(E): F): Result<T, F>` | itself | `Err($f($error))` |
| `andThen(callable(T): Result<U, F>): Result<U, E\|F>` | `$f($value)` | itself |
| `orElse(callable(E): Result<U, F>): Result<T\|U, F>` | itself | `$f($error)` |
| `catchTag(class-string<C>\|C&UnitEnum $tag, callable(C): Result<U, F>): Result<T\|U, E\|F>` | itself | `$f($error)` if the error is an instance of the class / is the enum case, else itself |
| `inspect(callable(T): mixed): static` | calls `$f`, returns itself | itself |
| `inspectErr(callable(E): mixed): static` | itself | calls `$f`, returns itself |
| `match(callable(T): A $ok, callable(E): B $err): A\|B` | `$ok($value)` | `$err($error)` |
| `unwrap(): T` | value | throws `UnwrapError('Called unwrap() on Err')` |
| `expect(string $message): T` | value | throws `UnwrapError($message)` |
| `unwrapErr(): E` | throws `UnwrapError('Called unwrapErr() on Ok')` | error |
| `unwrapOr(U $fallback): T\|U` | value | `$fallback` |
| `unwrapOrElse(callable(E): U): T\|U` | value | `$f($error)` |
| `bind(): Generator<int, Err<E>, mixed, T>` | returns the value | yields itself |
| `jsonSerialize(): array` | `['ok' => true, 'value' => …]` | `['ok' => false, 'error' => …]` |

`map`, `mapErr`, `andThen`, `orElse` and `catchTag` are `#[\NoDiscard]`: cast to `(void)` to discard on purpose.

## Laws

[`tests/LawsTest.php`](../../tests/LawsTest.php) checks these on generated values (set `RESULT_LAWS_SEED` to replay a run):

- functor identity: `$r->map(fn ($x) => $x) == $r`
- functor composition: `$r->map($f)->map($g) == $r->map(fn ($x) => $g($f($x)))`
- monad left identity: `ok($a)->andThen($f) == $f($a)`
- monad right identity: `$r->andThen(ok(...)) == $r`
- associativity: `$r->andThen($f)->andThen($g) == $r->andThen(fn ($x) => $f($x)->andThen($g))`
- `orElse` mirrors `andThen` on the error side: `err($e)->orElse($f) == $f($e)`
