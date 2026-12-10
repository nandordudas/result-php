# API reference

Namespace `Plumber\Result`. Import the functions with `use function Plumber\Result\{ok, err, …};`.

## Types

### `interface Result<T, E>` (sealed: `Ok | Err`)

Implemented only by `Ok` and `Err`. Both are `final readonly` and immutable. A method that passes a result through unchanged returns the same instance. Extends `JsonSerializable`.

### `final readonly class Ok<T> implements Result<T, never>`

`public mixed $value`.

### `final readonly class Err<E> implements Result<never, E>`

`public mixed $error`.

### Narrowed return types

`Ok` and `Err` declare narrower native return types than the interface (PHP return types are covariant):

| Method | `Ok<T>` | `Err<E>` |
| --- | --- | --- |
| `map` | `Ok<U>` | `static` (itself) |
| `mapErr` | `static` | `Err<F>` |
| `andThen` | `Result<U, F>` | `static` |
| `ensure` | `Result<T, F>` | `static` |
| `orElse`, `catch` | `static` | `Result<U, F>` |
| `unwrap`, `expect` | `T` | `never` |
| `unwrapErr` | `never` | `E` |

So `ok(1)->map(fn ($n) => $n * 2)` is an `Ok<int>`, and code after `$err->unwrap()` is unreachable for the analyzers.

## Exceptions (`Plumber\Result\Exception`)

Everything the library throws implements the marker interface `ResultException` (`extends \Throwable`).

| Class | Extends | Thrown by | Kind |
| --- | --- | --- | --- |
| `UnwrapError` | `\Error` | `unwrap`, `expect`, `unwrapErr`, `assert_ok`, `assert_err` | defect. `public readonly mixed $cause` holds the unexpected error or value, and `getPrevious()` returns it when it's a `Throwable`. The message never contains the payload (it may hold user data), so log `$cause` when you need it |
| `GeneratorError` | `\Error` | `gen()` when the body yields anything but an `Err` (use `yield from $r->bind()`), or a generator resumed after an `Err` | defect |
| `InvalidArgumentException` | `\InvalidArgumentException` | `from_array()` on a malformed shape | untrusted input, so `try_catch()` catches it |

## Functions

| Signature | Description |
| --- | --- |
| `ok(T $value = null): Ok<T>` | Success. |
| `err(E $error): Err<E>` | Expected failure. |
| `try_catch(callable(): T $f, ?callable(Exception): E $onThrow = null): Result<T, E>` | `Ok($f())`, or `Err` of the caught `\Exception` (mapped by `$onThrow`). An `\Error` propagates. Without `$onThrow`, `E` is `Exception`. |
| `gen(callable(): Generator<int, Err<E>, mixed, Result<T, F>> $body): Result<T, E\|F>` | Do-notation with `yield from $r->bind()`. See [Generators](../guide/generators.md). |
| `all(iterable<K, Result<T, E>> $results): Result<array<K, T>, E>` | The first `Err`, or `Ok` of all values with their keys (`Result<list<T>, E>` for a list). Stops at the first `Err`. A generator that repeats a key keeps the last value for it. |
| `partition(iterable<K, Result<T, E>> $results): array{array<K, T>, array<K, E>}` | `[$values, $errors]`, both under the original keys. Reads every result, unlike `all()`. Accepts generators; one that repeats a key keeps the last value or error for it. |
| `assert_ok(Result<T, E> $r, string $message = 'Expected Ok, got Err'): void` | Throws `UnwrapError` unless `Ok`. Afterwards `$r` is `Ok<T>`. |
| `assert_err(Result<T, E> $r, string $message = 'Expected Err, got Ok'): void` | Throws `UnwrapError` unless `Err`. Afterwards `$r` is `Err<E>`. |
| `is_result_array(mixed $value): bool` | Shape check: `['ok' => true, 'value' => …]` or `['ok' => false, 'error' => …]`. |
| `from_array(array{ok: true, value: T}\|array{ok: false, error: E} $array): Result<T, E>` | Rebuilds a result from `toArray()` or decoded JSON. Throws `Exception\InvalidArgumentException` on a malformed shape. |

`ok`, `err`, `try_catch`, `gen`, `all`, `partition`, `is_result_array` and `from_array` are `#[\NoDiscard]`.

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
| `catch(class-string<C>\|C&UnitEnum $type, callable(C): Result<U, F>): Result<T\|U, E\|F>` | itself | `$f($error)` if the error is an instance of the class / is the enum case, else itself |
| `inspect(callable(T): mixed): static` | calls `$f` (its return value is ignored), returns itself | itself |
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

`isOk`, `isErr`, `map`, `mapErr`, `andThen`, `ensure`, `orElse`, `catch`, `unwrapOr`, `toArray` and `jsonSerialize` are `#[\NoDiscard]`: cast to `(void)` to discard on purpose.

`catch()` does not narrow `E`: the result keeps the handled type, and a `$type` that can't occur in `E` is accepted (its handler never runs).

`toArray()` and `jsonSerialize()` keep the payload as is. A `Throwable` error encodes as `{}` and a pure enum makes `json_encode()` fail, so map such errors with `mapErr()` first.

## Laws

[`tests/LawsTest.php`](https://github.com/plumberphp/result-php/blob/main/tests/LawsTest.php) checks these on generated values (set `RESULT_LAWS_SEED` to replay a run):

- functor identity: `$r->map(fn ($x) => $x) == $r`
- functor composition: `$r->map($f)->map($g) == $r->map(fn ($x) => $g($f($x)))`
- monad left identity: `ok($a)->andThen($f) == $f($a)`
- monad right identity: `$r->andThen(ok(...)) == $r`
- associativity: `$r->andThen($f)->andThen($g) == $r->andThen(fn ($x) => $f($x)->andThen($g))`
- `orElse` mirrors `andThen` on the error side: `err($e)->orElse($f) == $f($e)`
- `ensure` with a passing predicate is identity: `$r->ensure(fn () => true, $f) === $r`
- `ensure` is a filtering `andThen`: `$r->ensure($p, $f) == $r->andThen(fn ($x) => $p($x) ? ok($x) : err($f($x)))`
- `mapErr` identity and composition, the same as `map` on the error side
- `catch` is an `orElse` filtered by type, and passes anything else through as the same instance
- `partition` agrees with `all`: `all($rs)` is `Ok` iff `partition($rs)[1] === []`, and then holds `partition($rs)[0]`; otherwise it holds the first error
