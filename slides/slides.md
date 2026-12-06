---
theme: default
title: result-php
titleTemplate: '%s: typed Result<T, E> for PHP 8.5'
info: |
  Expected failures as values, checked by PHPStan and Mago. Defects keep throwing.
  Docs: https://nandordudas.github.io/result-php/
author: Nandor Dudas
favicon: /logo.svg
colorSchema: dark
routerMode: hash
transition: slide-left
lineNumbers: false
download: false
fonts:
  sans: Figtree Variable
  mono: Maple Mono
  provider: none
layout: center
class: text-center
---

<img src="/logo.svg" class="mx-auto w-28 mb-6" alt="result-php logo">

# <span class="gradient-title">result-php</span>

Typed `Result<T, E>` for PHP 8.5

<div class="opacity-70 mt-4">
Expected failures as values, checked by PHPStan and Mago. Defects keep throwing.
</div>

<div class="abs-b mb-8 w-full text-sm opacity-60">
composer require nandordudas/result-php
</div>

---

# The problem: `@throws` isn't checked

```php {4,6|11-16}
/**
 * @throws JsonException
 * @throws InvalidArgumentException
 */
function parse_port(string $text): int
{
    $data = json_decode($text, flags: JSON_THROW_ON_ERROR);
    // …
}

$port = parse_port($text);
// Nothing makes this caller handle either exception.
// Add a third one later: still nothing.
// The first to learn about it is production.
```

<v-click>

A `Result<T, E>` puts the failure in the **return type**. The analyzer makes every caller deal with it.

</v-click>

---

# From throw to Result

````md magic-move {lines: true}
```php
function parse_port(string $text): int
{
    $data = json_decode($text, flags: JSON_THROW_ON_ERROR);
    if (!is_int($data->port ?? null)) {
        throw new InvalidArgumentException('missing port');
    }

    return $data->port;
}

try {
    echo 'listening on ' . parse_port($text);
} catch (JsonException|InvalidArgumentException $e) {
    echo 'invalid config';
}
```

```php
/** @return Result<int, ConfigError> */
function parse_port(string $text): Result
{
    $data = json_decode($text);
    if (json_last_error() !== JSON_ERROR_NONE) {
        return err(ConfigError::InvalidJson);
    }
    if (!is_int($data->port ?? null)) {
        return err(ConfigError::MissingPort);
    }

    return ok($data->port);
}

echo parse_port($text)->match(
    ok: fn(int $port): string => "listening on {$port}",
    err: fn(ConfigError $e): string => "invalid config: {$e->name}",
);
```

```php
/** @return Result<int, ConfigError> */
function parse_port(string $text): Result
{
    $data = json_decode($text);
    if (json_last_error() !== JSON_ERROR_NONE) {
        return err(ConfigError::InvalidJson);
    }
    if (!is_int($data->port ?? null)) {
        return err(ConfigError::MissingPort);
    }

    return ok($data->port);
}

echo parse_port($text)
    ->catch(ConfigError::MissingPort, fn(): Result => ok(3000))
    ->match(
        ok: fn(int $port): string => "listening on {$port}",
        err: fn(ConfigError $e): string => "invalid config: {$e->name}",
    );
```
````

---

# The one rule

| | Examples | Becomes |
| --- | --- | --- |
| **Expected failure**: the caller can act on it | invalid input, not found, insufficient funds, a timeout | `Err` |
| **Defect**: a bug or a broken invariant | `TypeError`, a null where none can be, a failed assertion | `throw` |

<v-clicks>

- `try_catch()` catches `\Exception` only, never `\Error`.
- `gen()`, `all()` and the methods catch nothing.
- `UnwrapError` and `GeneratorError` extend `\Error`, so nothing swallows them.

</v-clicks>

---

# Errors are enums and classes

<div grid="~ cols-2 gap-6">

```php
enum ConfigError
{
    case InvalidJson;
    case MissingPort;
    case PortOutOfRange;
}

final readonly class InsufficientFunds
{
    public function __construct(
        public int $balance,
        public int $amount,
    ) {}
}
```

```php
$result
    // recover one case, like a catch clause
    ->catch(ConfigError::MissingPort, fn() => ok(3000))
    // handle the rest with native match
    ->match(
        ok: fn(Config $c) => "port {$c->port}",
        err: fn(ConfigError $e) => match ($e) {
            ConfigError::InvalidJson => 'bad JSON',
            ConfigError::PortOutOfRange => 'bad port',
        },
    );
```

</div>

No stack trace is built: an enum case is a singleton, a readonly class is one small object.

---

# Narrow with `isErr()`, not `instanceof`

````md magic-move
```php
$user = find_user($id);           // Result<User, NotFound>
if ($user instanceof Err) {
    return $user;
}

echo $user->value->name;          // PHPStan: mixed. The T is gone.
```

```php
$user = find_user($id);           // Result<User, NotFound>
if ($user->isErr()) {
    return $user;                 // Err<NotFound>
}

echo $user->value->name;          // Ok<User>: typed
```
````

<v-click>

`isOk()` / `isErr()` carry `@phpstan-assert-if-true Ok<T> $this`. With `instanceof`, PHPStan loses `T` and `E`, and Mago types an `Err`'s error as `T`.

</v-click>

---

# Composing steps

````md magic-move
```php
$data = decode($body);
if ($data->isErr()) {
    return $data;
}

$order = validate($data->value);
if ($order->isErr()) {
    return $order;
}

return ok($order->value->total());
```

```php
return decode($body)
    ->andThen(validate(...))
    ->map(fn(Order $order): float => $order->total());
```
````

<v-click>

Both are typed `Result<float, DecodeError|ValidationError>`. Early returns read well in PHP; `andThen` shines for short pipelines, and `fn` captures earlier values automatically.

</v-click>

---

# `gen()`: when the steps need each other

```php {all|5-7|9-10|12-13}
function transfer(PDO $db, string $from, string $to, int $amount): Result
{
    return in_transaction($db, static fn(): Result => gen(
        static function () use ($db, $from, $to, $amount): Generator {
            yield from account_exists($db, $from)->bind();
            yield from account_exists($db, $to)->bind();
            run($db, 'UPDATE … balance + ? WHERE id = ?', [$amount, $to]);

            $debited = run($db, 'UPDATE … balance - ? WHERE id = ? AND balance >= ?',
                [$amount, $from, $amount])->rowCount();

            return $debited === 1 ? ok("sent {$amount}")
                : err(new InsufficientFunds($from, $amount));
        },
    ));
}
```

`yield from $r->bind()` unwraps an `Ok` or stops at the first `Err`, like Rust's `?`.

---
layout: two-cols
layoutClass: gap-8
---

# How one `gen()` call runs

- The body runs until a `bind()` meets an `Err`.
- `gen()` destroys the generator, so its `finally` blocks run **before** it returns the `Err`.
- Exceptions from the body are not caught.
- Use it for 3+ dependent steps or cleanup on every exit. It costs ~1.8× a manual check.

::right::

<iframe class="diagram" src="https://nandordudas.github.io/result-php/diagrams/gen.html?embed=1&theme=dark" title="gen(): how one call runs" loading="lazy"></iframe>

---

# Exceptions cost more the deeper you are

PHP builds the backtrace of the **whole** call stack when an exception is constructed.

| Per expected failure | depth 0 | depth 25 | depth 50 |
| --- | --- | --- | --- |
| `throw` + `catch` | 0.49 µs | 2.37 µs | 4.14 µs |
| `return err(Enum::Case)` | 0.14 µs | 0.14 µs | 0.15 µs |
| **`err()` is faster by** | **3.6×** | **17×** | **28×** |

<v-click>

On the happy path a Result adds ~0.6 µs per request. Avoid exceptions at the source (`json_decode()` + `json_last_error()`), and failures get cheaper than successes.

<div class="text-sm opacity-60 mt-2">PHP 8.5.13, OPcache on, JIT off, Apple M5. <code>composer bench</code></div>

</v-click>

---

# The whole picture

<iframe class="diagram" style="height: 440px" src="https://nandordudas.github.io/result-php/diagrams/result-flow.html?embed=1&theme=dark" title="How a value becomes a handled Result" loading="lazy"></iframe>

---

# Checked to the end

<v-clicks>

- **PHPStan level max and Mago**: generics, narrowing, sealed `Ok|Err`, compile-time type tests.
- **`#[\NoDiscard]`** on every transformation: a discarded `$result->map(…)` is a runtime warning and a static error. Write `(void)` when you mean it.
- **100% coverage, 100% mutation score**, property-tested functor and monad laws.
- **No runtime dependencies.** `require` holds only `php`.

</v-clicks>

---

# Recipes

Runnable examples, checked in CI:

- [Form validation & controllers](https://nandordudas.github.io/result-php/recipes/forms): every invalid field at once, one `match` to status codes
- [HTTP client](https://nandordudas.github.io/result-php/recipes/http): typed failures and a retry policy over error classes
- [File management](https://nandordudas.github.io/result-php/recipes/files): `false` + warning → `Err`, atomic writes
- [Database transaction](https://nandordudas.github.io/result-php/recipes/transaction): Ok commits, Err rolls back
- [Database layer](https://nandordudas.github.io/result-php/recipes/database): missing rows and constraint violations as Errs, typed rows, a cache
- [State machine](https://nandordudas.github.io/result-php/recipes/state-machine): a refused event is an Err with the reasons to show
- [Queues and worker processes](https://nandordudas.github.io/result-php/recipes/queue): Results as JSON across a process boundary

---
layout: center
class: text-center
---

# <span class="gradient-title">composer require nandordudas/result-php</span>

[Documentation](https://nandordudas.github.io/result-php/) · [GitHub](https://github.com/nandordudas/result-php) · [result-ts](https://nandordudas.github.io/result-ts/)
