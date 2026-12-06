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
use function NandorDudas\Result\from_json;
use function NandorDudas\Result\gen;
use function NandorDudas\Result\ok;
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

    $recovered = $config->catchTag(ConfigError::BadPort, static function (ConfigError $e): Result {
        assertType('NandorDudas\Result\Tests\Fixtures\ConfigError::BadPort', $e);

        return ok(new Config(3000));
    });
    assertType(
        'NandorDudas\Result\Result<NandorDudas\Result\Tests\Fixtures\Config, NandorDudas\Result\Tests\Fixtures\ConfigError>',
        $recovered,
    );

    $found = find_user_id('')->catchTag(NotFound::class, static function (NotFound $e): Result {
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
    assertType('NandorDudas\Result\Result<int, string>', from_json($json));
}
