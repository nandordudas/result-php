<?php

declare(strict_types=1);

// Compile-time tests: PHPStan checks every assertType() here (`composer analyze`).
// PHPUnit and Mago's analyzer skip this folder; nothing in it runs.

namespace NandorDudas\Result\Tests\Types;

use Exception;
use Generator;
use JsonException;
use NandorDudas\Result\Result;
use NandorDudas\Result\Tests\Fixtures\Config;
use NandorDudas\Result\Tests\Fixtures\ConfigError;
use NandorDudas\Result\Tests\Fixtures\NotFound;

use function NandorDudas\Result\all;
use function NandorDudas\Result\assert_ok;
use function NandorDudas\Result\err;
use function NandorDudas\Result\from_array;
use function NandorDudas\Result\gen;
use function NandorDudas\Result\ok;
use function NandorDudas\Result\partition;
use function NandorDudas\Result\try_catch;
use function PHPStan\Testing\assertType;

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
    assertType('NandorDudas\Result\Ok<int>', ok(1));
    assertType('NandorDudas\Result\Ok<null>', ok());
    assertType('NandorDudas\Result\Err<string>', err('boom'));
    assertType(
        'NandorDudas\Result\Err<NandorDudas\Result\Tests\Fixtures\ConfigError::BadPort>',
        err(ConfigError::BadPort),
    );
}

function narrowing(): void
{
    $config = parse_config('{}');
    assertType(
        'NandorDudas\Result\Result<NandorDudas\Result\Tests\Fixtures\Config, NandorDudas\Result\Tests\Fixtures\ConfigError>',
        $config,
    );

    if ($config->isOk()) {
        assertType('NandorDudas\Result\Tests\Fixtures\Config', $config->value);
    }

    if ($config->isErr()) {
        assertType('NandorDudas\Result\Err<NandorDudas\Result\Tests\Fixtures\ConfigError>', $config);
        assertType('NandorDudas\Result\Tests\Fixtures\ConfigError', $config->error);
    }
}

function asserting(): void
{
    $config = parse_config('{}');
    assert_ok($config);
    assertType('NandorDudas\Result\Ok<NandorDudas\Result\Tests\Fixtures\Config>', $config);
    assertType('NandorDudas\Result\Tests\Fixtures\Config', $config->value);
}

function transforming(): void
{
    $config = parse_config('{}');

    assertType(
        'NandorDudas\Result\Result<int, NandorDudas\Result\Tests\Fixtures\ConfigError>',
        $config->map(static fn(Config $c): int => $c->port),
    );
    assertType(
        'NandorDudas\Result\Result<NandorDudas\Result\Tests\Fixtures\Config, string>',
        $config->mapErr(static fn(ConfigError $e): string => $e->name),
    );
    assertType(
        'NandorDudas\Result\Result<int, NandorDudas\Result\Tests\Fixtures\ConfigError|NandorDudas\Result\Tests\Fixtures\NotFound>',
        $config->andThen(static fn(Config $c): Result => find_user_id((string) $c->port)),
    );
    assertType(
        'NandorDudas\Result\Result<NandorDudas\Result\Tests\Fixtures\Config, NandorDudas\Result\Tests\Fixtures\ConfigError|NandorDudas\Result\Tests\Fixtures\NotFound>',
        $config->ensure(
            static fn(Config $c): bool => $c->port > 1_024,
            static fn(Config $c): NotFound => new NotFound("port {$c->port}"),
        ),
    );
    assertType('NandorDudas\Result\Result<int|NandorDudas\Result\Tests\Fixtures\Config, never>', $config->orElse(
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
    assertType('NandorDudas\Result\Tests\Fixtures\Config', $config->unwrap());
    assertType('NandorDudas\Result\Tests\Fixtures\ConfigError', $config->unwrapErr());
}

function catching_tags(): void
{
    $config = parse_config('{}');

    $recovered = $config->catch(ConfigError::BadPort, static function (ConfigError $e): Result {
        assertType('NandorDudas\Result\Tests\Fixtures\ConfigError::BadPort', $e);

        return ok(new Config(3000));
    });
    assertType(
        'NandorDudas\Result\Result<NandorDudas\Result\Tests\Fixtures\Config, NandorDudas\Result\Tests\Fixtures\ConfigError>',
        $recovered,
    );

    $found = find_user_id('')->catch(NotFound::class, static function (NotFound $e): Result {
        assertType('NandorDudas\Result\Tests\Fixtures\NotFound', $e);

        return ok(0);
    });
    assertType('NandorDudas\Result\Result<int, NandorDudas\Result\Tests\Fixtures\NotFound>', $found);
}

function generators(): void
{
    $result = gen(static function (): Generator {
        $config = yield from parse_config('{}')->bind();
        assertType('NandorDudas\Result\Tests\Fixtures\Config', $config);
        $id = yield from find_user_id('ada')->bind();
        assertType('int', $id);

        return ok($config->port + $id);
    });

    assertType(
        'NandorDudas\Result\Result<int, NandorDudas\Result\Tests\Fixtures\ConfigError|NandorDudas\Result\Tests\Fixtures\NotFound>',
        $result,
    );
}

function collections(): void
{
    assertType('NandorDudas\Result\Result<array<int, int>, string>', all([ok(1), err('e')]));
    assertType('NandorDudas\Result\Result<array<string, int>, never>', all(['a' => ok(1), 'b' => ok(2)]));
    assertType('array{array<0|1, int>, array<0|1, string>}', partition([ok(1), err('e')]));
    assertType("array{array<'a'|'b', int>, array<'a'|'b', never>}", partition(['a' => ok(1), 'b' => ok(2)]));
}

/**
 * @param array{ok: true, value: int}|array{ok: false, error: string} $json
 */
function interop(array $json): void
{
    assertType('NandorDudas\Result\Result<int, Exception>', try_catch(static fn(): int => 1));
    assertType('NandorDudas\Result\Result<int, string>', try_catch(
        static fn(): int => 1,
        static fn(Exception $e): string => $e->getMessage(),
    ));
    assertType('NandorDudas\Result\Result<int, string>', from_array($json));
}

function narrowed_variants(): void
{
    // Ok and Err narrow the interface's return types, so a known variant keeps its type.
    assertType('NandorDudas\Result\Ok<decimal-int-string>', ok(1)->map(static fn(int $n): string => (string) $n));
    assertType('NandorDudas\Result\Ok<int>', ok(1)->mapErr(static fn(mixed $e): string => 'x'));
    assertType('NandorDudas\Result\Ok<int>', ok(1)->orElse(static fn(mixed $e): Result => ok(2)));
    assertType('NandorDudas\Result\Err<string>', err('e')->map(static fn(mixed $v): int => 1));
    assertType('NandorDudas\Result\Err<int<0, max>>', err('e')->mapErr(static fn(string $e): int => strlen($e)));
    assertType('NandorDudas\Result\Err<string>', err('e')->andThen(static fn(mixed $v): Result => ok(1)));
    // The error callback may ignore the value, e.g. for a constant enum case.
    assertType('NandorDudas\Result\Result<int, string>', ok(1)->ensure(
        static fn(int $n): bool => $n > 0,
        static fn(): string => 'not positive',
    ));
    assertType('NandorDudas\Result\Err<string>', err('e')->ensure(
        static fn(mixed $v): bool => true,
        static fn(mixed $v): int => 1,
    ));
    assertType('int', ok(1)->unwrap());
    assertType('int', ok(1)->unwrapOr('fallback'));
    assertType("'fallback'", err('e')->unwrapOr('fallback'));
    assertType('string', err('e')->unwrapErr());

    // A side-effect callback's return value is ignored, so one that returns a value is accepted.
    assertType('NandorDudas\Result\Ok<int>', ok(1)->inspect(static fn(int $n): int => $n));
}

function arrays(): void
{
    $array = ok(1)->toArray();
    assertType('array{ok: true, value: int}', $array);
    assertType('NandorDudas\Result\Result<int, never>', from_array($array));
}
