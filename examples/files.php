<?php

declare(strict_types=1);

// File management: PHP's filesystem functions return false and raise a warning. One helper turns
// that into an Err carrying the warning, and the operations on top return error classes.
// Run: php examples/files.php

namespace Plumber\Result\Examples\Files;

use NoDiscard;
use Plumber\Result\Result;

use function Plumber\Result\err;
use function Plumber\Result\ok;

require_once __DIR__ . '/../vendor/autoload.php';

// #region errors
final readonly class NotFound
{
    public function __construct(
        public string $path,
    ) {}
}

final readonly class AlreadyExists
{
    public function __construct(
        public string $path,
    ) {}
}

final readonly class IoFailed
{
    public function __construct(
        public string $path,
        public string $message,
    ) {}
}

/**
 * Runs a filesystem call: `false` plus a warning becomes an Err with the warning's text, and
 * nothing is printed.
 *
 * @template T
 *
 * @param callable(): (T|false) $call
 *
 * @return Result<T, IoFailed>
 */
#[NoDiscard]
function fs(string $path, callable $call): Result
{
    $warning = 'unknown error';
    set_error_handler(static function (int $_, string $message) use (&$warning): bool {
        $warning = $message;

        return true;
    });
    try {
        $value = $call();
    } finally {
        restore_error_handler();
    }

    return $value === false ? err(new IoFailed($path, $warning)) : ok($value);
}

// #endregion errors

// #region operations
/**
 * @return Result<string, NotFound|IoFailed>
 */
#[NoDiscard]
function read_text(string $path): Result
{
    return is_file($path) ? fs($path, static fn(): string|false => file_get_contents($path)) : err(new NotFound($path));
}

/**
 * Atomic write: readers see the old content or the new content, never half a file. The temporary
 * file is removed on every path except success.
 *
 * @return Result<int, IoFailed> the number of bytes written
 */
#[NoDiscard]
function write_atomic(string $path, string $content): Result
{
    $temp = dirname($path) . '/.' . bin2hex(random_bytes(8)) . '.tmp';
    $committed = false;
    try {
        $bytes = fs($path, static fn(): int|false => file_put_contents($temp, $content, LOCK_EX));
        if ($bytes->isErr()) {
            return $bytes;
        }

        $moved = fs($path, static fn(): bool => rename($temp, $path));
        if ($moved->isErr()) {
            return $moved;
        }

        $committed = true;

        return $bytes;
    } finally {
        if (!$committed && is_file($temp)) {
            unlink($temp);
        }
    }
}

/**
 * Copies only when the target doesn't exist yet. The check is not atomic: another process may
 * create the target before the rename, which then overwrites it. Where that matters, create the
 * target with fopen($to, 'x') or link() the temp file instead of renaming it.
 *
 * @return Result<int, NotFound|AlreadyExists|IoFailed>
 */
#[NoDiscard]
function copy_new(string $from, string $to): Result
{
    if (file_exists($to)) {
        return err(new AlreadyExists($to));
    }

    return read_text($from)->andThen(static fn(string $text): Result => write_atomic($to, $text));
}

// #endregion operations

$dir = sys_get_temp_dir() . '/result-php-' . bin2hex(random_bytes(4));
mkdir($dir);

/**
 * @param Result<int|string, NotFound|AlreadyExists|IoFailed> $result
 */
function report(string $label, Result $result): void
{
    echo
        $label,
        ': ',
        $result->match(
            ok: static fn(int|string $value): string => is_int($value) ? "{$value} bytes" : "\"{$value}\"",
            err: static fn(NotFound|AlreadyExists|IoFailed $e): string => match (true) {
                $e instanceof NotFound => 'not found: ' . basename($e->path),
                $e instanceof AlreadyExists => 'already exists: ' . basename($e->path),
                $e instanceof IoFailed => 'I/O failed: ' . basename($e->path),
            },
        ),
        PHP_EOL;
}

report('write a.txt', write_atomic("{$dir}/a.txt", content: 'hello'));
report('copy a → b', copy_new("{$dir}/a.txt", "{$dir}/b.txt"));
report('copy a → b', copy_new("{$dir}/a.txt", "{$dir}/b.txt"));
report('read b.txt', read_text("{$dir}/b.txt"));
report('read c.txt', read_text("{$dir}/c.txt"));
report('write into missing dir', write_atomic("{$dir}/missing/d.txt", content: 'x'));
$files = array_values(array_diff((array) scandir($dir), ['.', '..']));
echo 'files left: ', implode(', ', $files), PHP_EOL;

foreach ($files as $file) {
    unlink("{$dir}/{$file}");
}

rmdir($dir);
