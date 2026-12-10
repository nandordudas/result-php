<?php

declare(strict_types=1);

// Compile-time tests: PHPStan checks every assertType() here (`composer analyze`).
// PHPUnit and Mago's analyzer skip this folder; nothing in it runs.

namespace Plumber\Result\Tests\Types;

use Exception;
use Generator;
use JsonException;
use Plumber\Result\Result;
use Plumber\Result\Tests\Fixtures\Config;
use Plumber\Result\Tests\Fixtures\ConfigError;
use Plumber\Result\Tests\Fixtures\NotFound;

use function PHPStan\Testing\assertType;
use function Plumber\Result\all;
use function Plumber\Result\assert_ok;
use function Plumber\Result\err;
use function Plumber\Result\from_array;
use function Plumber\Result\gen;
use function Plumber\Result\ok;
use function Plumber\Result\partition;
use function Plumber\Result\try_catch;

/**
 * @return Result<Config, ConfigError>
 */
function parse_config(string $text): Result
{
    return try_catch(
        static fn(): array => (array) json_decode($text, associative: true, flags: JSON_THROW_ON_ERROR),
        static fn(Exception $e): ConfigError => $e instanceof JsonException ? ConfigError::InvalidJson : throw $e,
    )->andThen(static fn(array $data): Result => is_int($data['port'] ?? null)
        ? ok(new Config($data['port']))
        : err(ConfigError::BadPort));
}

/**
 * @return Result<int, NotFound>
 */
function find_user_id(string $name): Result
{
    return $name === '' ? err(new NotFound('empty name')) : ok(strlen($name));
}

function constructors(): void
{
    assertType('Plumber\Result\Ok<int>', ok(1));
    assertType('Plumber\Result\Ok<null>', ok());
    assertType('Plumber\Result\Err<string>', err('boom'));
    assertType('Plumber\Result\Err<Plumber\Result\Tests\Fixtures\ConfigError::BadPort>', err(ConfigError::BadPort));
}

function narrowing(): void
{
    $config = parse_config('{}');
    assertType(
        'Plumber\Result\Result<Plumber\Result\Tests\Fixtures\Config, Plumber\Result\Tests\Fixtures\ConfigError>',
        $config,
    );

    if ($config->isOk()) {
        assertType('Plumber\Result\Tests\Fixtures\Config', $config->value);
    }

    if ($config->isErr()) {
        assertType('Plumber\Result\Err<Plumber\Result\Tests\Fixtures\ConfigError>', $config);
        assertType('Plumber\Result\Tests\Fixtures\ConfigError', $config->error);
    }
}

function asserting(): void
{
    $config = parse_config('{}');
    assert_ok($config);
    assertType('Plumber\Result\Ok<Plumber\Result\Tests\Fixtures\Config>', $config);
    assertType('Plumber\Result\Tests\Fixtures\Config', $config->value);
}

function transforming(): void
{
    $config = parse_config('{}');

    assertType(
        'Plumber\Result\Result<int, Plumber\Result\Tests\Fixtures\ConfigError>',
        $config->map(static fn(Config $c): int => $c->port),
    );
    assertType(
        'Plumber\Result\Result<Plumber\Result\Tests\Fixtures\Config, string>',
        $config->mapErr(static fn(ConfigError $e): string => $e->name),
    );
    assertType('Plumber\Result\Result<int, Plumber\Result\Tests\Fixtures\ConfigError|Plumber\Result\Tests\Fixtures\NotFound>', $config->andThen(static fn(
        Config $c,
    ): Result => find_user_id((string) $c->port)));
    assertType(
        'Plumber\Result\Result<Plumber\Result\Tests\Fixtures\Config, Plumber\Result\Tests\Fixtures\ConfigError|Plumber\Result\Tests\Fixtures\NotFound>',
        $config->ensure(
            static fn(Config $c): bool => $c->port > 1_024,
            static fn(Config $c): NotFound => new NotFound("port {$c->port}"),
        ),
    );
    assertType('Plumber\Result\Result<int|Plumber\Result\Tests\Fixtures\Config, never>', $config->orElse(
        static fn(): Result => ok(3000),
    ));
}

function handling(): void
{
    $config = parse_config('{}');

    assertType("'BadPort'|'InvalidJson'|int", $config->match(
        ok: static fn(Config $c): int => $c->port,
        err: static fn(ConfigError $e): string => $e->name,
    ));
    assertType('int', $config->map(static fn(Config $c): int => $c->port)->unwrapOr(3000));
    assertType('int|null', $config->map(static fn(Config $c): int => $c->port)->unwrapOr(null));
    assertType('Plumber\Result\Tests\Fixtures\Config', $config->unwrap());
    assertType('Plumber\Result\Tests\Fixtures\ConfigError', $config->unwrapErr());
}

function catching_tags(): void
{
    $config = parse_config('{}');

    $recovered = $config->catch(ConfigError::BadPort, static function (ConfigError $e): Result {
        assertType('Plumber\Result\Tests\Fixtures\ConfigError::BadPort', $e);

        return ok(new Config(3000));
    });
    assertType(
        'Plumber\Result\Result<Plumber\Result\Tests\Fixtures\Config, Plumber\Result\Tests\Fixtures\ConfigError>',
        $recovered,
    );

    $found = find_user_id('')->catch(NotFound::class, static function (NotFound $e): Result {
        assertType('Plumber\Result\Tests\Fixtures\NotFound', $e);

        return ok(0);
    });
    assertType('Plumber\Result\Result<int, Plumber\Result\Tests\Fixtures\NotFound>', $found);
}

function generators(): void
{
    $result = gen(static function (): Generator {
        $config = yield from parse_config('{}')->bind();
        assertType('Plumber\Result\Tests\Fixtures\Config', $config);
        $id = yield from find_user_id('ada')->bind();
        assertType('int', $id);

        return ok($config->port + $id);
    });

    assertType(
        'Plumber\Result\Result<int, Plumber\Result\Tests\Fixtures\ConfigError|Plumber\Result\Tests\Fixtures\NotFound>',
        $result,
    );
}

function collections(): void
{
    assertType('Plumber\Result\Result<list<int>, string>', all([ok(1), err('e')]));
    assertType('Plumber\Result\Result<array<string, int>, never>', all(['a' => ok(1), 'b' => ok(2)]));
    assertType('array{array<0|1, int>, array<0|1, string>}', partition([ok(1), err('e')]));
    assertType("array{array<'a'|'b', int>, array<'a'|'b', never>}", partition(['a' => ok(1), 'b' => ok(2)]));
}

/**
 * @param list<Result<int, string>> $list
 * @param array<string, Result<int, string>> $map
 * @param Generator<int, Result<int, string>> $generator
 */
function collections_by_shape(array $list, array $map, Generator $generator): void
{
    // A list stays a list<T>, so the value can go straight to a list<T> parameter.
    assertType('Plumber\Result\Result<list<int>, string>', all($list));
    assertType('Plumber\Result\Result<array<string, int>, string>', all($map));
    assertType('Plumber\Result\Result<array<int, int>, string>', all($generator));
    // Template defaults keep the empty input resolvable.
    assertType('Plumber\Result\Result<list<never>, never>', all([]));
    assertType('array{array{}, array{}}', partition([]));
}

/**
 * @param array{ok: true, value: int}|array{ok: false, error: string} $json
 */
function interop(array $json): void
{
    assertType('Plumber\Result\Result<int, Exception>', try_catch(static fn(): int => 1));
    assertType('Plumber\Result\Result<int, string>', try_catch(
        static fn(): int => 1,
        static fn(Exception $e): string => $e->getMessage(),
    ));
    assertType('Plumber\Result\Result<int, string>', from_array($json));
}

function narrowed_variants(): void
{
    // Ok and Err narrow the interface's return types, so a known variant keeps its type.
    assertType('Plumber\Result\Ok<decimal-int-string>', ok(1)->map(static fn(int $n): string => (string) $n));
    assertType('Plumber\Result\Ok<int>', ok(1)->mapErr(static fn(mixed $e): string => 'x'));
    assertType('Plumber\Result\Ok<int>', ok(1)->orElse(static fn(mixed $e): Result => ok(2)));
    assertType('Plumber\Result\Err<string>', err('e')->map(static fn(mixed $v): int => 1));
    assertType('Plumber\Result\Err<int<0, max>>', err('e')->mapErr(static fn(string $e): int => strlen($e)));
    assertType('Plumber\Result\Err<string>', err('e')->andThen(static fn(mixed $v): Result => ok(1)));
    // The error callback may ignore the value, e.g. for a constant enum case.
    assertType('Plumber\Result\Result<int, string>', ok(1)->ensure(
        static fn(int $n): bool => $n > 0,
        static fn(): string => 'not positive',
    ));
    assertType('Plumber\Result\Err<string>', err('e')->ensure(
        static fn(mixed $v): bool => true,
        static fn(mixed $v): int => 1,
    ));
    assertType('int', ok(1)->unwrap());
    assertType('int', ok(1)->unwrapOr('fallback'));
    assertType("'fallback'", err('e')->unwrapOr('fallback'));
    assertType('string', err('e')->unwrapErr());

    // A side-effect callback's return value is ignored, so one that returns a value is accepted.
    assertType('Plumber\Result\Ok<int>', ok(1)->inspect(static fn(int $n): int => $n));
    assertType('Plumber\Result\Err<string>', err('e')->inspect(static fn(mixed $v): int => 1));
    assertType('Plumber\Result\Ok<int>', ok(1)->catch(NotFound::class, static fn(NotFound $e): Result => ok(2)));
    assertType('Generator<int, Plumber\Result\Err<never>, mixed, int>', ok(1)->bind());
    assertType('Generator<int, Plumber\Result\Err<string>, mixed, never>', err('e')->bind());
}

function narrowed_never(): void
{
    // The variant that can only throw returns never, so code after it is unreachable.
    assertType('never', err('e')->unwrap());
}

function narrowed_never_expect(): void
{
    assertType('never', err('e')->expect('boom'));
}

function narrowed_never_unwrap_err(): void
{
    assertType('never', ok(1)->unwrapErr());
}

function arrays(): void
{
    $array = ok(1)->toArray();
    assertType('array{ok: true, value: int}', $array);
    assertType('Plumber\Result\Result<int, never>', from_array($array));
}
