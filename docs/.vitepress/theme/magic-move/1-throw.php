// Throwing: the failure isn't in the signature, and @throws isn't checked.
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
