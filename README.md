# result-php (PHP 7.2 port)

Typed `Result<T, E>` for PHP 7.2. This branch (`php-7.2`) is a port of
[result-php](https://github.com/nandordudas/result-php) for PHP 8.5, kept for code bases that
can't upgrade yet. Same namespace, same functions and methods; the
[documentation](https://nandordudas.github.io/result-php/) describes the 8.5 version, and the
differences are listed below.

Expected failures travel as typed `Err` values; defects keep throwing. Errors appear in
signatures (`@return Result<Config, ConfigError>`), so PHPStan makes callers handle them.

## Install

The port is not on Packagist. Add the repository and require the branch:

```json
{
    "repositories": [
        {"type": "vcs", "url": "https://github.com/nandordudas/result-php"}
    ],
    "require": {
        "nandordudas/result-php": "dev-php-7.2"
    }
}
```

Requires PHP ^7.2. For the type checks, use PHPStan 1.12 with bleeding edge (see
[Static analysis](#static-analysis)).

## Example

```php
use NandorDudas\Result\Result;

use function NandorDudas\Result\err;
use function NandorDudas\Result\gen;
use function NandorDudas\Result\ok;

interface ConfigError {}
final class InvalidJson implements ConfigError {}
final class BadPort implements ConfigError {}

/**
 * @return Result<array<mixed>, InvalidJson>
 */
function decode(string $json): Result
{
    $data = json_decode($json, true);

    return json_last_error() === JSON_ERROR_NONE && is_array($data) ? ok($data) : err(new InvalidJson());
}

/**
 * @param array<mixed> $data
 *
 * @return Result<int, BadPort>
 */
function port(array $data): Result
{
    $port = $data['port'] ?? null;

    return is_int($port) && $port > 0 && $port < 65536 ? ok($port) : err(new BadPort());
}

/**
 * @return Result<int, ConfigError>
 */
function parse_port(string $json): Result
{
    return gen(static function () use ($json) {
        $data = yield from decode($json)->bind();
        $port = yield from port($data)->bind();

        return ok($port);
    });
}

$port = parse_port('{"port": 0}')
    ->catch(BadPort::class, static function (): Result {
        return ok(8080);
    })
    ->unwrapOr(3000);
```

## Differences from the PHP 8.5 version

| 8.5 | 7.2 port |
|---|---|
| `final readonly class Ok/Err` | `final class` with `@readonly` public `$value` / `$error` (PHPStan bleeding edge rejects writes; PHP doesn't) |
| `#[\NoDiscard]` on every transformation | nothing: a discarded `$result->map(…)` is silently lost, so always assign or return a `Result` |
| enum cases as errors, `catch(ConfigError::BadPort, …)` | an interface per error family and a `final class` per case; `catch()` takes a class or interface name |
| native `never` / `static` / `mixed` return types | native `Result` or none; `@return never` / `@return static` in PHPDoc keep the narrowed types for PHPStan |
| `@phpstan-sealed Ok\|Err`, so any `isOk()` / `isErr()` narrows | PHPStan 1.x has no sealed interfaces: after an `if` without `else` leaves `Ok\|Err`, a second check doesn't narrow. Return early or use `else` |
| `match(ok: fn …, err: fn …)` | positional closures: `match(function ($v) { … }, function ($e) { … })` |
| PHPStan 2 + Mago | PHPStan 1.12 only |

## Static analysis

```neon
includes:
    - phar://phpstan.phar/conf/bleedingEdge.neon

parameters:
    level: max
```

Bleeding edge is what enforces the `@readonly` properties. The generics (`@template`,
`@phpstan-assert-if-true`) work at any level.

## Development

```sh
composer install
composer check   # validate, PHPStan (level max), PHPUnit with 100% line and method coverage of src/
```

The tests run on PHP 7.2 with PHPUnit 8.5. `tests/Types/ResultTypes.php` holds compile-time
`assertType()` checks that only PHPStan runs.

## License

[MIT](./LICENSE)
