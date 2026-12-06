// Result: the failure is in the type, and PHPStan and Mago check every caller.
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
