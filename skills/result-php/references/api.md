# API (PHP 7.2 port)

Namespace `NandorDudas\Result`. Functions: `use function NandorDudas\Result\{ok, err, …};`. PHP ^7.2, no runtime dependencies.

## Types

- `interface Result<T, E>`: `JsonSerializable`. `Ok` and `Err` are the only implementations; never implement it. (Not marked sealed: PHPStan 1.x doesn't support it, see "Static analysis".)
- `final class Ok<T> implements Result<T, never>`: `public $value` (`@var T`, `@readonly`).
- `final class Err<E> implements Result<never, E>`: `public $error` (`@var E`, `@readonly`).

Immutable: the properties are set in the constructor and `@readonly` (enforced by PHPStan bleeding edge, not by PHP). A method that passes a result through returns the same instance (`$this`).

PHP 7.2 has no covariant return types, so every method's native return type is `Result` (or none, for the value getters). `Ok` and `Err` narrow it in PHPDoc, so for PHPStan a narrowed result keeps its precise type:

| Method | on `Ok<T>` | on `Err<E>` |
| --- | --- | --- |
| `map` | `@return Ok<U>` | `@return static` |
| `mapErr` | `@return static` | `@return Err<F>` |
| `andThen` | `@return Result<U, F>` | `@return static` |
| `orElse`, `catch` | `@return static` | `@return Result<U, F>` |
| `unwrap`, `expect` | `@return T` | `@return never` |
| `unwrapErr` | `@return never` | `@return E` |

## Functions

| Native signature | Generic types (PHPDoc) | Behavior |
| --- | --- | --- |
| `ok($value = null): Ok` | `T → Ok<T>` | Success. |
| `err($error): Err` | `E → Err<E>` | Expected failure. |
| `try_catch(callable $f, ?callable $onThrow = null): Result` | `callable(): T`, `callable(Exception): E` → `Result<T, E>` | `Ok($f())`, or `Err` of the caught `\Exception` mapped by `$onThrow` (throw inside it to let one through). `\Error` propagates. Without `$onThrow`, `E` is `Exception`. |
| `gen(callable $body): Result` | `callable(): Generator<int, Err<E>, mixed, Result<T, F>>` → `Result<T, E\|F>` | Runs the body; each `yield from $r->bind()` returns the value on `Ok` or stops `gen()` with that `Err`. The body returns a Result. Plain `yield` → `GeneratorError`. Exceptions propagate. |
| `all(iterable $results): Result` | `iterable<K, Result<T, E>>` → `Result<array<K, T>, E>` | `Ok` of all values with their keys, or the first `Err` (stops reading there). Accepts generators. |
| `assert_ok(Result $result, string $message = 'Expected Ok, got Err'): void` | | Throws `UnwrapError` unless `Ok`. Afterwards `$result` is `Ok<T>`. |
| `assert_err(Result $result, string $message = 'Expected Err, got Ok'): void` | | Throws `UnwrapError` unless `Err`. Afterwards `$result` is `Err<E>`. |
| `is_result_array($value): bool` | | Shape check: `['ok' => true, 'value' => …]` or `['ok' => false, 'error' => …]`. |
| `from_array(array $array): Result` | `array{ok: true, value: T}\|array{ok: false, error: E}` → `Result<T, E>` | Rebuilds a result from `toArray()` or decoded JSON. Malformed shape → `Exception\InvalidArgumentException`. Payload types are not checked. |

## Methods of `Result<T, E>`

| Native signature | Generic types (PHPDoc) | On `Ok` | On `Err` |
| --- | --- | --- | --- |
| `isOk(): bool` | narrows to `Ok<T>` | `true` | `false` |
| `isErr(): bool` | narrows to `Err<E>` | `false` | `true` |
| `map(callable $f): Result` | `callable(T): U` → `Result<U, E>` | `Ok($f($value))` | itself |
| `mapErr(callable $f): Result` | `callable(E): F` → `Result<T, F>` | itself | `Err($f($error))` |
| `andThen(callable $f): Result` | `callable(T): Result<U, F>` → `Result<U, E\|F>` | `$f($value)` | itself |
| `orElse(callable $f): Result` | `callable(E): Result<U, F>` → `Result<T\|U, F>` | itself | `$f($error)` |
| `catch(string $type, callable $f): Result` | `class-string<C>`, `callable(C): Result<U, F>` → `Result<T\|U, E\|F>` | itself | `$f($error)` if the error is an instance of the class or interface (`instanceof`), else itself |
| `inspect(callable $f): Result` | `callable(T): mixed` → `static` | calls `$f`, returns itself | itself |
| `inspectErr(callable $f): Result` | `callable(E): mixed` → `static` | itself | calls `$f`, returns itself |
| `match(callable $ok, callable $err)` | `callable(T): A`, `callable(E): B` → `A\|B` | `$ok($value)` | `$err($error)` |
| `unwrap()` | `T` | value | throws `UnwrapError('Called unwrap() on Err')` |
| `expect(string $message)` | `T` | value | throws `UnwrapError($message)` |
| `unwrapErr()` | `E` | throws `UnwrapError('Called unwrapErr() on Ok')` | error |
| `unwrapOr($default)` | `U` → `T\|U` | value | `$default` |
| `unwrapOrElse(callable $f)` | `callable(E): U` → `T\|U` | value | `$f($error)` |
| `bind(): Generator` | `Generator<int, Err<E>, mixed, T>` | returns the value | yields itself |
| `toArray(): array` | `array{ok: true, value: T}\|array{ok: false, error: E}` | `['ok' => true, 'value' => …]` | `['ok' => false, 'error' => …]` |
| `jsonSerialize(): array` | same | same as `toArray()` | same as `toArray()` |

No `#[\NoDiscard]` on 7.2: discarding the return value of `map`, `mapErr`, `andThen`, `orElse`, `catch`, `ok`, `err`, `try_catch`, `gen`, `all` or `from_array` is silent. Always assign, return or handle it.

## Exceptions (`NandorDudas\Result\Exception`)

All implement the marker interface `ResultException`.

| Class | Extends | Thrown by |
| --- | --- | --- |
| `UnwrapError` | `\Error` | `unwrap`, `expect`, `unwrapErr`, `assert_ok`, `assert_err`. `public $cause` (`@readonly`) is the unexpected error or value; `getPrevious()` returns it when it's a `Throwable`. |
| `GeneratorError` | `\Error` | `gen()` when the body yields without `bind()`, or a generator resumed after an `Err`. |
| `InvalidArgumentException` | `\InvalidArgumentException` | `from_array()` on a malformed shape. An `\Exception`, so `try_catch()` catches it. |

## Static analysis (PHPStan 1.12)

| | PHPStan 1.12 |
| --- | --- |
| `isOk()` / `isErr()` / `assert_ok()` narrowing | ✓ on a `Result<T, E>` |
| second `isOk()` / `isErr()` after an `if` without `else` | does not narrow (no sealed interfaces): return early or use `else` |
| `instanceof Ok` / `instanceof Err` | loses `T` / `E` |
| `gen()` closure types | add `@return Generator<…>` on the closure |
| writing `$ok->value` / `$err->error` | error with bleeding edge (`@readonly`) |
| discarded Result | not reported |

Recommended `phpstan.neon`:

```neon
includes:
    - phar://phpstan.phar/conf/bleedingEdge.neon
parameters:
    level: max
    phpVersion: 70200
    checkImplicitMixed: true
```
