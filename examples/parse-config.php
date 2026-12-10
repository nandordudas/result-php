<?php

declare(strict_types=1);

// Turn throwing code into a Result, chain the steps that can fail, and handle both outcomes.
// Run: php examples/parse-config.php

namespace Plumber\Result\Examples;

use Exception;
use JsonException;
use NoDiscard;
use Plumber\Result\Result;

use function Plumber\Result\err;
use function Plumber\Result\ok;
use function Plumber\Result\try_catch;

require_once __DIR__ . '/../vendor/autoload.php';

// #region parse
enum ConfigError
{
    case InvalidJson;
    case MissingPort;
    case PortOutOfRange;
}

final readonly class Config
{
    public function __construct(
        public int $port,
    ) {}
}

/**
 * @return Result<Config, ConfigError>
 */
#[NoDiscard]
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

// #endregion parse

// #region handle
foreach (['{"port": 8080}', '{oops', '{}', '{"port": 70000}'] as $text) {
    echo
        parse_config($text)
            ->catch(ConfigError::MissingPort, static fn(): Result => ok(new Config(3000)))
            ->match(
                ok: static fn(Config $config): string => "listening on {$config->port}",
                err: static fn(ConfigError $error): string => "invalid config: {$error->name}",
            ),
        PHP_EOL;
}

// #endregion handle
