---
name: result-php
description: Applies the PHP 7.2 port of the nandordudas/result-php library (typed Result<T, E>, Ok/Err, gen() with bind(); port of the PHP 8.5 library) in PHP 7.2 code. Use when writing or reviewing PHP 7.2 code that returns, chains or handles a Result; when converting try/catch or false/null-returning code to Result; when designing a function's error types (final error classes, error-family interfaces); or when a Result crosses a JSON, queue, cache, HTTP or UI boundary.
metadata:
  author: Nandor Dudas
  version: '2026.12.07-php72'
---

# result-php (PHP 7.2 port)

`nandordudas/result-php` puts failures in the type. Two words decide every choice:

- **Expected failure**: something the caller can act on (invalid input, not found, conflict, timeout). Return `err(…)` with an instance of a small final error class.
- **Defect**: a bug or a broken invariant. `throw`. The library never catches it: `gen()`, `all()` and the methods catch nothing, and `try_catch()` catches `\Exception` only, never `\Error`.

This is the PHP 7.2 port: no enums, no `readonly`, no `#[\NoDiscard]`. Every sample here is plain 7.2 (closures with `use`, positional arguments, no `match`, no arrow functions, no named arguments).

Read the references when the task needs them:

- [references/api.md](references/api.md): every function and method. Read it before using one you haven't used in this session.
- [references/migration.md](references/migration.md): converting existing throwing, `false`- or `null`-returning code.
- [references/recipes.md](references/recipes.md): HTTP client with retry, PDO transactions, files, form validation and controllers, queues and JSON.

Everything is in the `NandorDudas\Result` namespace (group `use` works on 7.2):

```php
use NandorDudas\Result\{Err, Ok, Result};
use function NandorDudas\Result\{all, err, gen, ok, try_catch};
```

## Writing a function that can fail

1. **List the expected failures.** Each becomes a `final class`. Several cases of one kind form a family: an interface plus one final class per case (the 7.2 stand-in for an enum). A class that carries data gets public `@readonly` properties set in the constructor. Don't extend `Exception`: nothing throws it, and an exception builds a stack trace on construction.

   ```php
   interface ConfigError {}
   final class InvalidJson implements ConfigError {}
   final class MissingPort implements ConfigError {}

   final class NotFound
   {
       /**
        * @var string
        *
        * @readonly
        */
       public $id;

       public function __construct(string $id)
       {
           $this->id = $id;
       }
   }
   ```

2. **Declare both types in the docblock**: native return type `Result`, generics in `@return Result<User, NotFound|Forbidden>`. PHPStan checks them.
3. **Compose:**
   - 1–2 steps → `->andThen(…)`, `->map(…)`, `->mapErr(…)`.
   - Early return → `if ($r->isErr()) { return $r; }`. The narrowed `Err<E>` is a `Result<never, E>`, so returning it typechecks for any success type.
   - 3+ dependent steps, or cleanup on every exit → `gen()`:

     ```php
     return gen(
         /** @return Generator<int, Err<AccountNotFound|InsufficientFunds>, mixed, Ok<string>> */
         static function () use ($bank, $from, $amount): Generator {
             $balance = yield from $bank->balance($from)->bind();
             $remaining = yield from debit($balance, $amount)->bind();

             return ok("left {$remaining}");
         }
     );
     ```

   - Independent results → `all([…])` or `all(['a' => …, 'b' => …])`: keys kept, first `Err` wins and reading stops there.
   - Every failure at once (forms) → run each validator, then collect the `error`s of the `Err`s into one error class (see recipes).
4. **Wrap throwing code once, at the edge**: `try_catch($f, $onThrow)`. Map known exceptions to error types and rethrow the rest:

   ```php
   $response = try_catch(
       static function () use ($client, $url) {
           return $client->get($url);
       },
       static function (Exception $e) use ($url): Timeout {
           if ($e instanceof TimeoutException) {
               return new Timeout($url);
           }

           throw $e;
       }
   );
   ```

   Inside your own code, return `err(…)` directly.
5. **Cleanup**: `try { … } finally { … }` inside the `gen()` body. On an `Err`, `gen()` destroys the generator and PHP runs the pending `finally` blocks before `gen()` returns.

Done when: every expected failure is a type in `@return`, no `throw` remains on an expected path, no `try`/`catch` wraps code that already returns a Result, and PHPStan passes.

## Handling a Result

- **Always use the Result.** There is no `#[\NoDiscard]` on 7.2: a Result that isn't assigned, returned or handled is silently lost, and its `Err` with it. Never call `map`/`andThen`/`catch`/… as a bare statement.
- Narrow with `$r->isOk()` / `$r->isErr()`, then read `$r->value` / `$r->error` (public `@readonly` properties; read them only after narrowing). **Not `instanceof`**: PHPStan narrows `instanceof Ok` to `Ok<mixed>`.
- **Narrow once, then return early or use `else`.** PHPStan 1.x has no sealed interfaces: after an `if ($r->isOk()) { … }` without `else`, a second `isOk()`/`isErr()` check on the same variable does not narrow it.

  ```php
  if ($r->isErr()) {
      return $r;
  }

  $user = $r->value;   // $r is Ok<User> here
  ```

- One expression for both cases: `$r->match(function (User $u) { … }, function ($e) { … })` (first callback for `Ok`, second for `Err`).
- Per error type: an `instanceof` chain inside the `Err` callback that ends in a throw, so a new error type is a loud defect instead of a silent default:

  ```php
  $status = $r->match(
      static function (Config $c): int {
          return 200;
      },
      static function ($e): int {
          if ($e instanceof InvalidJson) {
              return 400;
          }
          if ($e instanceof NotFound) {
              return 404;
          }

          throw new \Error('Unhandled error ' . get_class($e));
      }
  );
  ```

- Recover one kind: `$r->catch(NotFound::class, function (NotFound $e) { return ok(User::guest()); })`. A family interface recovers every case: `$r->catch(ConfigError::class, …)`. Matching is `instanceof`. The handled type stays in `E`.
- Defaults: `unwrapOr($default)`, `unwrapOrElse(function ($e) { … })`.
- Side effects (logging, metrics): `inspect(…)`, `inspectErr(…)`. They return the same instance.
- `unwrap()` / `expect($msg)` / `assert_ok($r)` only in tests, bootstrapping, or at proven invariants. They throw `Exception\UnwrapError` (an `\Error`) with the unexpected error in `$cause`.

## Boundaries

- **JSON, queues, caches, worker processes**: `json_encode($r)` or `$r->toArray()` give `{"ok":true,"value":…}` / `{"ok":false,"error":…}`. On receipt: `is_result_array($data)`, then `from_array($data)`. `from_array` checks the shape, not the payload's types: validate the value and error from untrusted senders.
- **Error objects encode as their public properties** (a data-less class becomes `{}`), so the class is lost. `mapErr` to a string code first and map the code back to a class on receipt (see recipes).
- **Never send an internal error to a client.** `mapErr` it to a public shape first and log the original server-side.
- **HTTP controllers**: `$r->match($onOk, $onErr)` with an `instanceof` chain in `$onErr` turns each error type into a status code.
- **Frameworks that expect exceptions** (validation, queue retries): convert at the edge with `expect()` or an `Err` callback that throws the framework's exception. Keep Results inside.

## Static analysis

PHPStan 1.12 at `level: max` with bleeding edge, which is what enforces the `@readonly` properties:

```neon
includes:
    - phar://phpstan.phar/conf/bleedingEdge.neon
parameters:
    level: max
    phpVersion: 70200
```

PHPStan reports a discarded call only for methods marked `@phpstan-pure` ("on a separate line has no effect"). The library's methods aren't marked (they call your callbacks), so a discarded Result is not reported: review for it.

## Review checklist

- [ ] Expected failures are `err(…)` with an instance of a final error class; defects still throw.
- [ ] Every function returning a Result has `@return Result<T, E>` with concrete types, no `mixed` error.
- [ ] No `try`/`catch` around code that already returns a Result; `try_catch` at the edge maps known exceptions and rethrows the rest.
- [ ] Narrowing uses `isOk()` / `isErr()`, not `instanceof`, then returns early or uses `else`.
- [ ] Error handlers are `instanceof` chains ending in a throw, not a fallback that hides a new type.
- [ ] `gen()` closures have a `@return Generator<int, Err<E>, mixed, Result<T, F>>` docblock; every yield is `yield from $r->bind()`; no `yield` inside `finally`.
- [ ] Every Result is assigned, returned or handled; none is dropped as a bare statement.
- [ ] `unwrap` / `expect` / `assert_ok` appear only in tests or at proven invariants.
- [ ] Errors sent to clients or encoded to JSON are mapped to a public, encodable shape.

## Gotchas

- Always `yield from $r->bind()`. `yield from $r` without `bind()` doesn't return the value, and a plain `yield` makes `gen()` throw `GeneratorError`.
- The `gen()` body returns a `Result` (`return ok($x)`), not a bare value.
- `yield` inside a `finally` block of a `gen()` body makes PHP throw when the generator is destroyed early. Clean up without yielding.
- `try_catch` without `$onThrow` gives `Result<T, Exception>`: an untyped error. Always pass a mapper outside of quick scripts.
- `catch()` does not remove the handled type from `E` (PHPStan can't subtract from a union).
- `catch()` takes a class or interface name, never an object: `catch(MissingPort::class, …)`, not `catch(new MissingPort(), …)`.
- Native return types are `Result` everywhere; the narrower `static` / `never` / `Ok<U>` / `Err<F>` types live in docblocks, so only PHPStan sees them.
- `inspect` / `inspectErr` callbacks are `callable(T): mixed`: their return value is ignored.
