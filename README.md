# result-php

[![CI](https://github.com/nandordudas/result-php/actions/workflows/ci.yml/badge.svg)](https://github.com/nandordudas/result-php/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/nandordudas/result-php?color=10b981)](https://packagist.org/packages/nandordudas/result-php)
[![PHP](https://img.shields.io/packagist/dependency-v/nandordudas/result-php/php)](./composer.json)
[![license](https://img.shields.io/github/license/nandordudas/result-php)](./LICENSE)
[![docs](https://img.shields.io/badge/docs-nandordudas.github.io%2Fresult--php-7c3aed)](https://nandordudas.github.io/result-php/)

**[Documentation →](https://nandordudas.github.io/result-php/)** guide and API reference.

Typed `Result<T, E>` for PHP 8.5. The PHP counterpart of [result-ts](https://github.com/nandordudas/result-ts).

Errors appear in signatures (`@return Result<Config, ConfigError>`), so PHPStan and Mago make callers handle them. With generators, the code reads like straight-line PHP.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="./docs/result-flow-dark.svg">
  <source media="(prefers-color-scheme: light)" srcset="./docs/result-flow-light.svg">
  <img alt="How a value becomes a handled Result: throwing code goes through try_catch() and your own functions return ok() or err(); both produce Result&lt;T, E&gt;, which flows through combinators or gen() (running finally blocks on early exit) to handling with match, catch and unwrapOr, or crosses a JSON / queue boundary as an array." src="./docs/result-flow-light.svg" width="574">
</picture>

Expected failures travel as typed `Err` values; defects keep throwing. Diagram source: [`docs/diagrams/result-flow.architecture.json`](./docs/diagrams/result-flow.architecture.json) (made with [archify](https://github.com/tt-a1i/archify)).

- `Result` is a sealed interface with two `final readonly` implementations, `Ok` and `Err`. Methods work on a `Result` without narrowing, and `isOk()` / `isErr()` narrow it for the analyzers.
- `gen()` provides do-notation: `$x = yield from $result->bind();` returns the value, or exits early with the `Err` like Rust's `?`. On early exit the generator is destroyed first, so its `finally` blocks run.
- Typed errors use what PHP already has: an enum case (`ConfigError::BadPort`) or an error class (`NotFound`). `catch()` handles one of them like a `catch` clause; native `match` handles the rest.
- Transformations carry `#[\NoDiscard]`: discarding `$result->map(…)` is a runtime warning and a static error. Use `(void)` when you mean it.
- Expected failures become `Err`. Defects keep throwing: `try_catch()` catches only `\Exception`, never `\Error`, and nothing else catches at all.
- `Ok` and `Err` narrow the interface's return types: `never` where a method only throws, `static` where it returns itself. A known variant keeps its precise type.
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
        ->ensure(
            static fn(int $port): bool => $port >= 1 && $port <= 65_535,
            static fn(): ConfigError => ConfigError::PortOutOfRange,
        )
        ->map(static fn(int $port): Config => new Config($port));
}

echo parse_config($text)
    ->catch(ConfigError::MissingPort, static fn(): Result => ok(new Config(3000)))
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
| Create | `ok($value)`, `err($error)`, `try_catch($f, $onThrow)`, `from_array($array)` |
| Check | `isOk()`, `isErr()`, `assert_ok($r)`, `assert_err($r)`, `is_result_array($x)` |
| Transform | `map`, `mapErr`, `andThen`, `ensure`, `orElse`, `catch` |
| Side effects | `inspect`, `inspectErr` |
| Handle | `match(ok:, err:)`, `unwrapOr`, `unwrapOrElse`, `unwrap`, `expect`, `unwrapErr` |
| Combine | `gen($generator)`, `all($results)`, `partition($results)` |
| Serialize | `toArray()`, `json_encode($result)`: `{"ok":true,"value":…}` / `{"ok":false,"error":…}` |
| Throws | `Exception\UnwrapError`, `Exception\GeneratorError` (`\Error`: defects), `Exception\InvalidArgumentException`; all implement `Exception\ResultException` |

Everything lives in the `NandorDudas\Result` namespace. The helpers are namespaced functions (`use function NandorDudas\Result\ok;`). Full reference: [`docs/reference/api.md`](https://nandordudas.github.io/result-php/reference/api).

## Agent skill

The package ships an agent skill (`skills/result-php`) that teaches coding agents (Claude Code, Cursor, Codex, OpenCode, GitHub Copilot) to apply the library: expected failures vs. defects, enum and class errors, `gen()` with cleanup, boundaries, migration from `try` / `catch`, and a review checklist.

```sh
npx skills add nandordudas/result-php
```

More: [AI agent skill](https://nandordudas.github.io/result-php/guide/agent-skill).

## Documentation

- [Getting started](https://nandordudas.github.io/result-php/guide/getting-started)
- [Why Result](https://nandordudas.github.io/result-php/guide/why): expected failures vs. defects
- [Errors: enums and classes](https://nandordudas.github.io/result-php/guide/errors)
- [Generators](https://nandordudas.github.io/result-php/guide/generators)
- [Interop: exceptions, JSON, collections](https://nandordudas.github.io/result-php/guide/interop)
- [Static analysis: PHPStan and Mago](https://nandordudas.github.io/result-php/guide/static-analysis)
- [Coming from result-ts](https://nandordudas.github.io/result-php/guide/from-result-ts)
- [API reference](https://nandordudas.github.io/result-php/reference/api)

## Development

```sh
composer install
composer check      # validate → mago format --check → mago lint → mago analyze + PHPStan max → PHPUnit (100% coverage gate)
composer mutation   # Infection, 100% MSI required
```

See [CONTRIBUTING.md](./CONTRIBUTING.md).

## License

[MIT](./LICENSE)
