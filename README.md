# result-php

[![CI](https://github.com/nandordudas/result-php/actions/workflows/ci.yml/badge.svg)](https://github.com/nandordudas/result-php/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/nandordudas/result-php?color=10b981)](https://packagist.org/packages/nandordudas/result-php)
[![PHP](https://img.shields.io/packagist/dependency-v/nandordudas/result-php/php)](./composer.json)
[![license](https://img.shields.io/github/license/nandordudas/result-php)](./LICENSE)

Typed `Result<T, E>` for PHP 8.5. The PHP counterpart of [result-ts](https://github.com/nandordudas/result-ts).

Errors appear in signatures (`@return Result<Config, ConfigError>`), so PHPStan and Mago make callers handle them. With generators, the code reads like straight-line PHP.

- `Result` is a sealed interface with two `final readonly` implementations, `Ok` and `Err`. Methods work on a `Result` without narrowing, and `isOk()` / `isErr()` narrow it for the analyzers.
- `gen()` provides do-notation: `$x = yield from $result->bind();` returns the value, or exits early with the `Err` like Rust's `?`. On early exit the generator is destroyed first, so its `finally` blocks run.
- Typed errors use what PHP already has: an enum case (`ConfigError::BadPort`) or an error class (`NotFound`). `catchTag()` handles one of them; native `match` handles the rest.
- Transformations carry `#[\NoDiscard]`: discarding `$result->map(…)` is a runtime warning and a static error. Use `(void)` when you mean it.
- Expected failures become `Err`. Defects keep throwing: `try_catch()` catches only `\Exception`, never `\Error`, and nothing else catches at all.
- Generics for PHPStan (level max) and Mago, checked by compile-time type tests. Coverage is 100% and the MSI is 100%. The functor and monad laws are property-tested.
- There are no runtime dependencies.

## Install

```sh
composer require nandordudas/result-php
```

Requires PHP ≥ 8.5: `#[\NoDiscard]` and the `(void)` cast are 8.5 features.

## Example

```php
use NandorDudas\Result\Result;
use function NandorDudas\Result\{err, ok, try_catch};

enum ConfigError
{
    case InvalidJson;
    case MissingPort;
    case PortOutOfRange;
}

/** @return Result<Config, ConfigError> */
function parse_config(string $text): Result
{
    return try_catch(
        static fn(): mixed => json_decode($text, associative: true, flags: JSON_THROW_ON_ERROR),
        static fn(Exception $e): ConfigError => $e instanceof JsonException ? ConfigError::InvalidJson : throw $e,
    )
        ->andThen(static fn(mixed $data): Result => is_array($data) && is_int($data['port'] ?? null)
            ? ok($data['port'])
            : err(ConfigError::MissingPort))
        ->andThen(static fn(int $port): Result => $port >= 1 && $port <= 65_535
            ? ok(new Config($port))
            : err(ConfigError::PortOutOfRange));
}

echo parse_config($text)
    ->catchTag(ConfigError::MissingPort, static fn(): Result => ok(new Config(3000)))
    ->match(
        ok: static fn(Config $config): string => "listening on {$config->port}",
        err: static fn(ConfigError $error): string => "invalid config: {$error->name}",
    );
```

### Generators

```php
use function NandorDudas\Result\{gen, ok};

/** @return Result<string, AccountNotFound|InsufficientFunds> */
function transfer(Bank $bank, string $from, string $to, int $amount): Result
{
    return gen(
        /** @return Generator<int, Err<AccountNotFound|InsufficientFunds>, mixed, Ok<string>> */
        static function () use ($bank, $from, $to, $amount): Generator {
            $source = yield from $bank->balance($from)->bind();    // Err → gen() returns it
            $target = yield from $bank->balance($to)->bind();
            $remaining = yield from debit($source, $amount)->bind();

            $bank->balances[$from] = $remaining;
            $bank->balances[$to] = $target + $amount;

            return ok("sent {$amount}");
        },
    );
}
```

PHPStan infers the generator's types from its body. Mago needs the `@return` docblock on the closure.

Both examples run in CI: [`examples/`](./examples) (`php examples/transfer.php`).

## API at a glance

| | |
| --- | --- |
| Create | `ok($value)`, `err($error)`, `try_catch($f, $onThrow)`, `from_json($array)` |
| Check | `isOk()`, `isErr()`, `assert_ok($r)`, `assert_err($r)`, `is_result_json($x)` |
| Transform | `map`, `mapErr`, `andThen`, `orElse`, `catchTag` |
| Side effects | `inspect`, `inspectErr` |
| Handle | `match(ok:, err:)`, `unwrapOr`, `unwrapOrElse`, `unwrap`, `expect`, `unwrapErr` |
| Combine | `gen($generator)`, `all($results)` |
| Serialize | `json_encode($result)` gives `{"ok":true,"value":…}` / `{"ok":false,"error":…}` |

Everything lives in the `NandorDudas\Result` namespace. The helpers are namespaced functions (`use function NandorDudas\Result\ok;`). Full reference: [`docs/reference/api.md`](./docs/reference/api.md).

## Documentation

- [Getting started](./docs/guide/getting-started.md)
- [Why Result](./docs/guide/why.md): expected failures vs. defects
- [Errors: enums and classes](./docs/guide/errors.md)
- [Generators](./docs/guide/generators.md)
- [Interop: exceptions, JSON, collections](./docs/guide/interop.md)
- [Static analysis: PHPStan and Mago](./docs/guide/static-analysis.md)
- [Coming from result-ts](./docs/guide/from-result-ts.md)
- [API reference](./docs/reference/api.md)

## Development

```sh
composer install
composer check      # validate → mago format --check → mago lint → mago analyze + PHPStan max → PHPUnit (100% coverage gate)
composer mutation   # Infection, 100% MSI required
```

See [CONTRIBUTING.md](./CONTRIBUTING.md).

## License

[MIT](./LICENSE)
