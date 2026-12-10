<?php

declare(strict_types=1);

// HTTP client: every failure mode is an error class in the signature, not a surprise exception.
// A retry helper retries only what the error type says is transient.
// Run: php examples/http-client.php

namespace Plumber\Result\Examples\Http;

use Exception;
use NoDiscard;
use Plumber\Result\Result;
use RuntimeException;

use function Plumber\Result\err;
use function Plumber\Result\ok;
use function Plumber\Result\try_catch;

require_once __DIR__ . '/../vendor/autoload.php';

// #region transport
final readonly class Response
{
    public function __construct(
        public int $status,
        public string $body,
    ) {}
}

final class TransportFailed extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly bool $timedOut = false,
    ) {
        parent::__construct($message);
    }
}

/**
 * The seam to your HTTP stack: curl, a PSR-18 client, or file_get_contents() with a stream context.
 */
interface Transport
{
    /**
     * @throws TransportFailed when no response arrives.
     */
    public function get(string $url, float $timeout): Response;
}

// #endregion transport

// #region get-json
final readonly class NetworkError
{
    public function __construct(
        public string $url,
    ) {}
}

final readonly class Timeout
{
    public function __construct(
        public string $url,
        public float $seconds,
    ) {}
}

final readonly class HttpStatus
{
    public function __construct(
        public string $url,
        public int $status,
    ) {}
}

final readonly class InvalidJson
{
    public function __construct(
        public string $url,
        public string $message,
    ) {}
}

/**
 * @return Result<mixed, NetworkError|Timeout|HttpStatus|InvalidJson>
 */
#[NoDiscard]
function get_json(Transport $transport, string $url, float $timeout = 5.0): Result
{
    $response = try_catch(
        static fn(): Response => $transport->get($url, $timeout),
        static fn(Exception $e): NetworkError|Timeout => match (true) {
            $e instanceof TransportFailed && $e->timedOut => new Timeout($url, $timeout),
            $e instanceof TransportFailed => new NetworkError($url),
            default => throw $e,
        },
    );
    if ($response->isErr()) {
        return $response;
    }

    $status = $response->value->status;
    if ($status < 200 || $status > 299) {
        return err(new HttpStatus($url, $status));
    }

    // Decode without JSON_THROW_ON_ERROR: a failure is a value, and no exception trace is built.
    // @mago-expect analysis:mixed-assignment decoded JSON is mixed until decode_user() checks it
    $data = json_decode($response->value->body, associative: true);

    return json_last_error() === JSON_ERROR_NONE ? ok($data) : err(new InvalidJson($url, json_last_error_msg()));
}

// #endregion get-json

// #region decode
final readonly class DecodeError
{
    public function __construct(
        public string $path,
        public string $expected,
    ) {}
}

final readonly class User
{
    public function __construct(
        public int $id,
        public string $name,
    ) {}
}

/**
 * @return Result<User, DecodeError>
 */
#[NoDiscard]
function decode_user(mixed $json): Result
{
    return match (true) {
        !is_array($json) => err(new DecodeError('$', 'object')),
        !is_int($json['id'] ?? null) => err(new DecodeError('$.id', 'int')),
        !is_string($json['name'] ?? null) => err(new DecodeError('$.name', 'string')),
        default => ok(new User($json['id'], $json['name'])),
    };
}

/**
 * @return Result<User, NetworkError|Timeout|HttpStatus|InvalidJson|DecodeError>
 */
#[NoDiscard]
function get_user(Transport $transport, string $baseUrl, int $id): Result
{
    return get_json($transport, "{$baseUrl}/users/{$id}")->andThen(decode_user(...));
}

// #endregion decode

// #region retry
/**
 * Retries while the error is transient, with exponential backoff.
 *
 * @template T
 * @template E
 *
 * @param callable(): Result<T, E> $attempt
 * @param callable(E): bool $isRetryable
 * @param callable(int): void $sleep receives the delay in milliseconds
 *
 * @return Result<T, E>
 */
#[NoDiscard]
function with_retry(callable $attempt, callable $isRetryable, int $retries, callable $sleep): Result
{
    $result = $attempt();
    for ($i = 0; $i < $retries && $result->isErr() && $isRetryable($result->error); $i++) {
        $sleep(100 * (2 ** $i));
        $result = $attempt();
    }

    return $result;
}

/**
 * Network failures, timeouts, 5xx and 429 are worth another try. Client errors and bad payloads are final.
 */
function is_transient(NetworkError|Timeout|HttpStatus|InvalidJson|DecodeError $error): bool
{
    return (
        $error instanceof NetworkError
        || $error instanceof Timeout
        || $error instanceof HttpStatus
        && ($error->status >= 500 || $error->status === 429)
    );
}

// #endregion retry

/**
 * Answers from a script instead of the network, so the example is deterministic.
 */
final class ScriptedTransport implements Transport
{
    /**
     * @param array<string, list<Response|TransportFailed>> $script
     */
    public function __construct(
        private array $script,
    ) {}

    #[\Override]
    public function get(string $url, float $timeout): Response
    {
        $queue = $this->script[$url] ?? [];
        $next = array_shift($queue) ?? new TransportFailed('no route');
        $this->script[$url] = $queue;
        echo "  GET {$url} → ", $next instanceof Response ? $next->status : $next->getMessage(), PHP_EOL;

        return $next instanceof Response ? $next : throw $next;
    }
}

$api = 'https://api.test';
$transport = new ScriptedTransport([
    "{$api}/users/1" => [
        new Response(503, ''),
        new TransportFailed('timed out', timedOut: true),
        new Response(200, '{"id": 1, "name": "Ada"}'),
    ],
    "{$api}/users/2" => [new Response(404, '')],
    "{$api}/users/3" => [new Response(200, '{"id": 3,')],
    "{$api}/users/4" => [new Response(200, '{"id": "4", "name": "Grace"}')],
]);

foreach ([1, 2, 3, 4] as $id) {
    echo "user {$id}", PHP_EOL;
    echo
        with_retry(
            static fn(): Result => get_user($transport, $api, $id),
            is_transient(...),
            retries: 3,
            sleep: static function (int $ms): void {
                echo "  retry in {$ms} ms", PHP_EOL;
            },
        )->match(
            ok: static fn(User $user): string => "  ok: {$user->name}",
            err: static fn(NetworkError|Timeout|HttpStatus|InvalidJson|DecodeError $e): string => match (true) {
                $e instanceof HttpStatus => "  failed: HTTP {$e->status}",
                $e instanceof InvalidJson => "  failed: invalid JSON ({$e->message})",
                $e instanceof DecodeError => "  failed: {$e->path} must be {$e->expected}",
                default => '  failed: ' . $e::class,
            },
        ),
        PHP_EOL;
}
