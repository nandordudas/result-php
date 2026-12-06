<?php

declare(strict_types=1);

// Results across a process boundary. A worker process sends each Result as JSON (toArray() via
// jsonSerialize()); the consumer checks the shape with is_result_array(), rebuilds it with
// from_array(), and validates the payload, because anything arriving over a pipe is untrusted.
// Run: php examples/queue.php

namespace NandorDudas\Result\Examples\Queue;

use NandorDudas\Result\Result;

use function NandorDudas\Result\err;
use function NandorDudas\Result\from_array;
use function NandorDudas\Result\is_result_array;
use function NandorDudas\Result\ok;

require_once __DIR__ . '/../vendor/autoload.php';

// #region worker
/**
 * A backed enum crosses JSON as its value; a pure enum or an object would not survive the trip.
 */
enum ResizeError: string
{
    case UnsupportedFormat = 'unsupported_format';
    case TooLarge = 'too_large';
}

/**
 * @param array{format: string, width: int, height: int} $job
 *
 * @return Result<array{width: int, height: int}, ResizeError>
 */
function resize(array $job): Result
{
    return match (true) {
        !in_array($job['format'], ['png', 'jpeg'], strict: true) => err(ResizeError::UnsupportedFormat),
        $job['width'] > 10_000 => err(ResizeError::TooLarge),
        default => ok(['width' => intdiv($job['width'], num2: 10), 'height' => intdiv($job['height'], num2: 10)]),
    };
}

/**
 * The worker process: one JSON job per line in, one JSON Result per line out.
 */
function work(): void
{
    while (($line = fgets(STDIN)) !== false) {
        /** @var array{format: string, width: int, height: int} $job */
        $job = json_decode($line, associative: true, flags: JSON_THROW_ON_ERROR);
        echo json_encode(resize($job), JSON_THROW_ON_ERROR), PHP_EOL;
    }
}

// #endregion worker

// #region consumer
final readonly class Thumbnail
{
    public function __construct(
        public int $width,
        public int $height,
    ) {}
}

final readonly class MalformedReply
{
    public function __construct(
        public string $reason,
    ) {}
}

/**
 * @return Result<Thumbnail, ResizeError|MalformedReply>
 */
function read_reply(string $line): Result
{
    // @mago-expect analysis:mixed-assignment untrusted input; is_result_array() checks the shape
    $data = json_decode($line, associative: true);
    if (!is_result_array($data)) {
        return err(new MalformedReply('not a Result'));
    }

    $reply = from_array($data);
    if ($reply->isErr()) {
        $error = is_string($reply->error) ? ResizeError::tryFrom($reply->error) : null;

        return err($error ?? new MalformedReply('unknown error'));
    }

    return thumbnail($reply->value);
}

/**
 * @return Result<Thumbnail, MalformedReply>
 */
function thumbnail(mixed $size): Result
{
    return is_array($size) && is_int($size['width'] ?? null) && is_int($size['height'] ?? null)
        ? ok(new Thumbnail($size['width'], $size['height']))
        : err(new MalformedReply('not a thumbnail'));
}

// #endregion consumer

if (array_key_exists('worker', (array) getopt('', ['worker']))) {
    work();

    exit(0);
}

$jobs = [
    ['format' => 'png', 'width' => 4000, 'height' => 3000],
    ['format' => 'gif', 'width' => 800, 'height' => 600],
    ['format' => 'jpeg', 'width' => 20_000, 'height' => 10_000],
];

$pipes = [];
$worker = proc_open([PHP_BINARY, __FILE__, '--worker'], [['pipe', 'r'], ['pipe', 'w']], $pipes);
$stdin = $pipes[0] ?? null;
$stdout = $pipes[1] ?? null;
if ($worker === false || $stdin === null || $stdout === null) {
    exit(1);
}

foreach ($jobs as $job) {
    fwrite($stdin, json_encode($job, JSON_THROW_ON_ERROR) . PHP_EOL);
}

fclose($stdin);
$replies = explode(PHP_EOL, trim((string) stream_get_contents($stdout)));
fclose($stdout);
proc_close($worker);

// A reply corrupted on the way, to show the consumer's validation.
$replies[] = '{"ok": true, "value": "4000x3000"}';

foreach ($replies as $line) {
    echo
        read_reply($line)->match(
            ok: static fn(Thumbnail $t): string => "thumbnail {$t->width}×{$t->height}",
            err: static fn(ResizeError|MalformedReply $e): string => $e instanceof ResizeError
                ? "failed: {$e->value}"
                : "malformed reply: {$e->reason}",
        ),
        PHP_EOL;
}
