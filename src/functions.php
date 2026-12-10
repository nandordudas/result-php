<?php

declare(strict_types=1);

namespace Plumber\Result;

use Exception;
use Generator;
use NoDiscard;
use Plumber\Result\Exception\GeneratorError;
use Plumber\Result\Exception\InvalidArgumentException;
use Plumber\Result\Exception\UnwrapError;

/**
 * Success.
 *
 * @template T
 *
 * @param T $value
 *
 * @return Ok<T>
 */
#[NoDiscard]
function ok(mixed $value = null): Ok
{
    return new Ok($value);
}

/**
 * Expected failure. Use an enum case or an error class as `$error` to match on it later.
 *
 * @template E
 *
 * @param E $error
 *
 * @return Err<E>
 */
#[NoDiscard]
function err(mixed $error): Err
{
    return new Err($error);
}

/**
 * Run code that throws and turn an `\Exception` into an `Err`.
 *
 * Only `\Exception` is caught: an `\Error` (`TypeError`, `ValueError`, `UnwrapError`, …) is a
 * defect and propagates. Map the exceptions you expect in `$onThrow` and rethrow the rest:
 * `fn (Exception $e) => $e instanceof JsonException ? ConfigError::InvalidJson : throw $e`.
 *
 * @template T
 * @template E
 *
 * @param callable(): T $f
 * @param (callable(Exception): E)|null $onThrow
 *
 * @return ($onThrow is null ? Result<T, Exception> : Result<T, E>)
 */
#[NoDiscard]
function try_catch(callable $f, ?callable $onThrow = null): Result
{
    try {
        return new Ok($f());
    } catch (Exception $exception) {
        if ($onThrow === null) {
            return new Err($exception);
        }

        return new Err($onThrow($exception));
    }
}

/**
 * Do-notation: inside the generator, `$value = yield from $result->bind();` unwraps an `Ok`,
 * or stops the generator and makes `gen()` return that `Err`. The body returns a `Result`.
 *
 * On early exit the generator is destroyed before `gen()` returns, so its `finally` blocks run
 * first (a `yield` inside such a `finally` makes PHP throw). Exceptions are not caught.
 *
 * @throws GeneratorError if the body yields anything but an `Err` (`yield from $result->bind()` is
 *         the intended form; a bare `yield $err` also stops the generator with that `Err`).
 *
 * @template T
 * @template E
 * @template F
 *
 * @param callable(): Generator<int, Err<E>, mixed, Result<T, F>> $body
 *
 * @return Result<T, E|F>
 */
#[NoDiscard]
function gen(callable $body): Result
{
    $generator = $body();
    if (!$generator->valid()) {
        return $generator->getReturn();
    }

    $yielded = $generator->current();
    if (!$yielded instanceof Err) {
        throw new GeneratorError('gen(): yield only through yield from $result->bind()');
    }

    // Destroy the generator now: its finally blocks run before gen() returns.
    unset($generator);

    return $yielded;
}

/**
 * The first `Err`, or an `Ok` of all values. Keys are kept, so lists stay lists and
 * associative arrays stay associative arrays. A generator that repeats a key (two `yield from`
 * of lists) keeps only the last value for it. Every item must be a `Result`.
 *
 * @template K of array-key
 * @template T = never
 * @template E = never
 *
 * @param iterable<K, Result<T, E>> $results
 *
 * @return ($results is list<Result<T, E>> ? Result<list<T>, E> : Result<array<K, T>, E>)
 */
#[NoDiscard]
function all(iterable $results): Result
{
    $values = [];
    foreach ($results as $key => $result) {
        if ($result->isErr()) {
            return $result;
        }

        $values[$key] = $result->value;
    }

    return new Ok($values);
}

/**
 * Split results into their values and their errors, both under their original keys. Unlike
 * `all()` it reads every result, so it suits a form that reports every invalid field. A generator
 * that repeats a key keeps only the last value or error for it.
 *
 * @template K of array-key
 * @template T = never
 * @template E = never
 *
 * @param iterable<K, Result<T, E>> $results
 *
 * @return array{array<K, T>, array<K, E>}
 */
#[NoDiscard]
function partition(iterable $results): array
{
    $values = [];
    $errors = [];
    foreach ($results as $key => $result) {
        if ($result->isErr()) {
            $errors[$key] = $result->error;
            continue;
        }

        $values[$key] = $result->value;
    }

    return [$values, $errors];
}

/**
 * Throws `UnwrapError` (with the error as `$cause`) unless `$result` is `Ok`; afterwards it is narrowed.
 *
 * @template T
 * @template E
 *
 * @param Result<T, E> $result
 *
 * @phpstan-assert Ok<T> $result
 *
 * @throws UnwrapError
 */
function assert_ok(Result $result, string $message = 'Expected Ok, got Err'): void
{
    if ($result instanceof Err) {
        throw new UnwrapError($message, $result->error);
    }
}

/**
 * Throws `UnwrapError` (with the value as `$cause`) unless `$result` is `Err`; afterwards it is narrowed.
 *
 * @template T
 * @template E
 *
 * @param Result<T, E> $result
 *
 * @phpstan-assert Err<E> $result
 *
 * @throws UnwrapError
 */
function assert_err(Result $result, string $message = 'Expected Err, got Ok'): void
{
    if ($result instanceof Ok) {
        throw new UnwrapError($message, $result->value);
    }
}

/**
 * Shape check for untrusted input (`json_decode($json, associative: true)`, a queue message):
 * `['ok' => true, 'value' => …]` or `['ok' => false, 'error' => …]`. The payload is not checked.
 *
 * @phpstan-assert-if-true array{ok: true, value: mixed}|array{ok: false, error: mixed} $value
 */
#[NoDiscard]
function is_result_array(mixed $value): bool
{
    if (!is_array($value) || !array_key_exists('ok', $value) || !is_bool($value['ok'])) {
        return false;
    }

    return array_key_exists($value['ok'] ? 'value' : 'error', $value);
}

/**
 * Rebuild a `Result` from `toArray()` / decoded JSON. The shape is validated; the payload types
 * are the caller's claim, so validate them if the data is untrusted.
 *
 * @template T = never
 * @template E = never
 *
 * @param array{ok: true, value: T}|array{ok: false, error: E} $array
 *
 * @return Result<T, E>
 *
 * @throws InvalidArgumentException if the shape is wrong.
 */
#[NoDiscard]
function from_array(array $array): Result
{
    if (!is_result_array($array)) {
        throw new InvalidArgumentException(
            "from_array(): expected ['ok' => true, 'value' => …] or ['ok' => false, 'error' => …]",
        );
    }

    return $array['ok'] ? new Ok($array['value']) : new Err($array['error']);
}
