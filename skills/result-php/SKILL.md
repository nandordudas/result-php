---
name: result-php
description: Applies the plumberphp/result-php library (typed Result<T, E>, Ok/Err, gen() with bind()) in PHP 8.5. Use when writing or reviewing PHP code that returns, chains or handles a Result; when converting try/catch or false/null-returning code to Result; when designing a function's error types (enums, readonly classes); or when a Result crosses a JSON, queue, cache, HTTP or UI boundary.
metadata:
  author: Nandor Dudas
  version: '2026.12.07'
---

# result-php

`plumberphp/result-php` puts failures in the type. Two words decide every choice:

- **Expected failure**: something the caller can act on (invalid input, not found, conflict, timeout). Return `err(…)` with an enum case or a small readonly class.
- **Defect**: a bug or a broken invariant. `throw`. The library never catches it: `gen()`, `all()` and the methods catch nothing, and `try_catch()` catches `\Exception` only, never `\Error`.

Read the references when the task needs them:

- [references/api.md](references/api.md): every function and method. Read it before using one you haven't used in this session.
- [references/migration.md](references/migration.md): converting existing throwing, `false`- or `null`-returning code.
- [references/recipes.md](references/recipes.md): HTTP client with retry, PDO transactions, files, form validation and controllers, queues and JSON.

Everything is in the `Plumber\Result` namespace:

```php
use Plumber\Result\{Err, Ok, Result};
use function Plumber\Result\{all, err, gen, ok, try_catch};
```

## Writing a function that can fail

1. **List the expected failures.** Each becomes a type: an enum case when it carries no data, a `final readonly class` when it does. Don't extend `Exception`: nothing throws it, and an exception builds a stack trace on construction.

   ```php
   enum ConfigError { case InvalidJson; case MissingPort; }

   final readonly class NotFound
   {
       public function __construct(public string $id) {}
   }
   ```

2. **Declare both types in the docblock**: native return type `Result`, generics in `@return Result<User, NotFound|Forbidden>`. Both PHPStan and Mago check them.
3. **Compose:**
   - 1–2 steps → `->andThen(…)`, `->map(…)`, `->mapErr(…)`.
   - Check a value → `->ensure(fn (int $p) => $p <= 65_535, fn () => ConfigError::PortOutOfRange)`, not an `andThen` with a `cond ? ok($x) : err(…)` ternary. The error callback gets the value (`fn (int $p) => new PortOutOfRange($p)`) and runs only on failure.
   - Early return → `if ($r->isErr()) { return $r; }`. The narrowed `Err<E>` is a `Result<never, E>`, so returning it typechecks for any success type.
   - 3+ dependent steps, or cleanup on every exit → `gen()`:

     ```php
     return gen(
         /** @return Generator<int, Err<AccountNotFound|InsufficientFunds>, mixed, Ok<string>> */
         static function () use ($bank, $from, $amount): Generator {
             $balance = yield from $bank->balance($from)->bind();
             $remaining = yield from debit($balance, $amount)->bind();
             return ok("left {$remaining}");
         },
     );
     ```

   - Independent results → `all([…])` or `all(['a' => …, 'b' => …])`: keys kept, first `Err` wins and reading stops there.
   - Every failure at once (forms) → `[$values, $errors] = partition([…])`: reads every result, keys kept on both sides. Wrap `$errors` in one error class (see recipes).
4. **Wrap throwing code once, at the edge**: `try_catch($f, $onThrow)`. Map known exceptions to error types and rethrow the rest: `static fn(Exception $e): Timeout => $e instanceof TimeoutException ? new Timeout($url) : throw $e`. Inside your own code, return `err(…)` directly.
5. **Cleanup**: `try { … } finally { … }` inside the `gen()` body. On an `Err`, `gen()` destroys the generator and PHP runs the pending `finally` blocks before `gen()` returns.

Done when: every expected failure is a type in `@return`, no `throw` remains on an expected path, no `try`/`catch` wraps code that already returns a Result, and `phpstan` / `mago analyze` pass.

## Handling a Result

- Narrow with `$r->isOk()` / `$r->isErr()`, then read `$r->value` / `$r->error`. **Not `instanceof`**: PHPStan narrows `instanceof Ok` to `Ok<mixed>`, and Mago types an `Err`'s `error` as `T`.
- One expression for both cases: `$r->match(ok: fn (User $u) => …, err: fn (NotFound|Forbidden $e) => …)`.
- Per error type: native `match` inside the `err:` callback. `match ($e) { ConfigError::InvalidJson => 400, … }` for enums, `match (true) { $e instanceof NotFound => 404, … }` for classes. PHPStan reports a missing arm; an unhandled value throws `\UnhandledMatchError` (a defect).
- Recover one kind: `$r->catch(NotFound::class, fn (NotFound $e) => ok(User::guest()))` or `$r->catch(ConfigError::MissingPort, fn () => ok(3000))`. Classes match with `instanceof`, enum cases with `===`. The handled type stays in `E`.
- Defaults: `unwrapOr($default)`, `unwrapOrElse(fn ($e) => …)`.
- Side effects (logging, metrics): `inspect(…)`, `inspectErr(…)`. They return the same instance.
- `unwrap()` / `expect($msg)` / `assert_ok($r)` only in tests, bootstrapping, or at proven invariants. They throw `Exception\UnwrapError` (an `\Error`) with the unexpected error in `$cause`.

## Boundaries

- **JSON, queues, caches, worker processes**: `json_encode($r)` or `$r->toArray()` give `{"ok":true,"value":…}` / `{"ok":false,"error":…}`. On receipt: `is_result_array($data)`, then `from_array($data)`. `from_array` checks the shape, not the payload's types: validate the value and error from untrusted senders. A `Throwable` error encodes as `{}` and a pure enum fails: `mapErr()` it first.
- **Pure enums can't be JSON-encoded.** Use a backed enum, or `mapErr(fn (ConfigError $e) => $e->name)` first.
- **Never send an internal error to a client.** `mapErr` it to a public shape first and log the original server-side.
- **HTTP controllers**: `$r->match(ok: … 200/201 …, err: fn ($e) => match (true) { … })` turns each error type into a status code.
- **Frameworks that expect exceptions** (Laravel/Symfony validation, queue retries): convert at the edge with `expect()` or a `match` that throws the framework's exception. Keep Results inside.

## Review checklist

- [ ] Expected failures are `err(…)` with an enum case or readonly class; defects still throw.
- [ ] Every function returning a Result has `@return Result<T, E>` with concrete types, no `mixed` error.
- [ ] No `try`/`catch` around code that already returns a Result; `try_catch` at the edge maps known exceptions and rethrows the rest.
- [ ] Narrowing uses `isOk()` / `isErr()`, not `instanceof`.
- [ ] Error handlers use `match` over the error types, not `if`/`else` chains or a `default` arm that hides a new type.
- [ ] `gen()` closures have a `@return Generator<int, Err<E>, mixed, Result<T, F>>` docblock (Mago needs it); every yield is `yield from $r->bind()`; no `yield` inside `finally`.
- [ ] No Result is discarded (`#[\NoDiscard]`); a deliberate discard is cast to `(void)`.
- [ ] `unwrap` / `expect` / `assert_ok` appear only in tests or at proven invariants.
- [ ] Errors sent to clients or encoded to JSON are mapped to a public, encodable shape.

## Gotchas

- Always `yield from $r->bind()`. `yield from $r` without `bind()` doesn't return the value, and a plain `yield` of anything but an `Err` makes `gen()` throw `GeneratorError`.
- The `gen()` body returns a `Result` (`return ok($x)`), not a bare value.
- `yield` inside a `finally` block of a `gen()` body makes PHP throw when the generator is destroyed early. Clean up without yielding.
- `try_catch` without `$onThrow` gives `Result<T, Exception>`: an untyped error. Always pass a mapper outside of quick scripts.
- `catch()` does not remove the handled type from `E` (PHPStan can't subtract from a union), and accepts a type that can't occur in `E`. Use `match` when exhaustiveness matters.
- PHPStan's discarded-`#[\NoDiscard]` error cannot be ignored with `@phpstan-ignore`; use `(void)`.
- `inspect` / `inspectErr` callbacks are `callable(T): mixed`, so arrow functions are fine.
- Performance: `err(Enum::Case)` costs ~0.07 µs at any stack depth; `throw` + `catch` costs 0.25–2 µs and grows with the stack. `gen()` adds ~0.2 µs per call over manual `isErr()` checks for two steps and beats a long `andThen` chain: use it for clarity, early returns in hot loops.
