# Recipes

Each is condensed from a runnable file in the repository's `examples/` (full versions on https://plumberphp.github.io/result-php/recipes/forms).

## HTTP client: typed failures, retry only what's transient

```php
/** @return Result<mixed, NetworkError|Timeout|HttpStatus|InvalidJson> */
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

    // Without JSON_THROW_ON_ERROR: a failure is a value, no exception trace.
    $data = json_decode($response->value->body, associative: true);

    return json_last_error() === JSON_ERROR_NONE ? ok($data) : err(new InvalidJson($url, json_last_error_msg()));
}

/**
 * @template T
 * @template E
 * @param callable(): Result<T, E> $attempt
 * @param callable(E): bool $isRetryable
 * @param callable(int): void $sleep receives the delay in milliseconds
 * @return Result<T, E>
 */
function with_retry(callable $attempt, callable $isRetryable, int $retries, callable $sleep): Result
{
    $result = $attempt();
    for ($i = 0; $i < $retries && $result->isErr() && $isRetryable($result->error); $i++) {
        $sleep(100 * (2 ** $i));
        $result = $attempt();
    }

    return $result;
}
```

Retry on a predicate over error types (network, timeout, 5xx, 429), never over messages.

## PDO transaction: Ok commits, Err rolls back

```php
/**
 * @template T
 * @template E
 * @param callable(): Result<T, E> $work
 * @return Result<T, E>
 */
#[\NoDiscard]
function in_transaction(PDO $db, callable $work): Result
{
    $db->beginTransaction();
    $committed = false;
    try {
        $result = $work();
        if ($result->isOk()) {
            $db->commit();
            $committed = true;
        }

        return $result;
    } finally {
        // on an Err and on any exception; skip it if $work ended the transaction itself,
        // or rollBack()'s own error would hide the original exception
        if (!$committed && $db->inTransaction()) {
            $db->rollBack();
        }
    }
}
```

- Inside, several dependent steps → `gen()` with `yield from $step->bind()`.
- SQL errors stay exceptions (`PDO::ERRMODE_EXCEPTION`). Map only what's expected: SQLSTATE class `23` (unique, foreign key, not null) → `ConstraintViolation`; a missing row → `RowNotFound`.
- Prefer a conditional write (`UPDATE … SET balance = balance - ? WHERE id = ? AND balance >= ?`, then check `rowCount()`) over read-then-write, so concurrent requests can't race.

## Files: `false` + warning → Err

```php
/**
 * @template T
 * @param callable(): (T|false) $call
 * @return Result<T, IoFailed>
 */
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

$text = fs($path, static fn(): string|false => file_get_contents($path));
```

Check for a missing file first (`is_file`) when the caller should see `NotFound` rather than a generic `IoFailed`. Write atomically: write a temp file, `rename()` it, delete the temp file in `finally`.

## Form validation and controllers: every invalid field at once

```php
/** @return Result<Signup, InvalidFields> */
function validate_signup(array $input): Result
{
    $email = email($input['email'] ?? null);          // Result<string, InvalidField>
    $password = password($input['password'] ?? null); // Result<string, InvalidField>

    if ($email->isOk() && $password->isOk()) {
        return ok(new Signup($email->value, $password->value));
    }

    [, $errors] = partition([$email, $password]); // array<int, InvalidField>, keys kept

    return err(new InvalidFields(array_values($errors)));
}

function signup_handler(UserRepository $users, array $body): HttpResponse
{
    return signup($users, $body)->match(
        ok: static fn(int $id): HttpResponse => new HttpResponse(201, ['id' => $id]),
        err: static fn(InvalidFields|EmailTaken|Unavailable $e): HttpResponse => match (true) {
            $e instanceof InvalidFields => new HttpResponse(422, ['errors' => $e->fields]),
            $e instanceof EmailTaken => new HttpResponse(409, ['error' => 'email already registered']),
            $e instanceof Unavailable => new HttpResponse(503, ['error' => 'try again later']),
        },
    );
}
```

`all()` stops at the first `Err`: use it when one failure is enough, `partition()` when the user needs every field. The `isOk() && …` check comes first because `partition()`'s values widen to a union when the fields have different types; the narrowed variables keep theirs.

## Queues, caches, worker processes: Results as JSON

Producer / worker:

```php
// the job line is untrusted too: decode_job() validates it, so a bad line is an Err reply, not a dead worker
echo json_encode(decode_job($line)->andThen(resize(...)), JSON_THROW_ON_ERROR), PHP_EOL;   // {"ok":false,"error":"too_large"}
```

Consumer (untrusted input):

```php
/** @return Result<Thumbnail, ResizeError|MalformedReply> */
function read_reply(string $line): Result
{
    $data = json_decode($line, associative: true);
    if (!is_result_array($data)) {
        return err(new MalformedReply('not a Result'));
    }

    $reply = from_array($data);
    if ($reply->isErr()) {
        $error = is_string($reply->error) ? ResizeError::tryFrom($reply->error) : null;

        return err($error ?? new MalformedReply('unknown error'));
    }

    return thumbnail($reply->value);   // validates the value's shape
}
```

Use backed enums for errors that cross JSON (pure enums can't be encoded), and rebuild them with `tryFrom`.

## State machines

A refused event (a guard said no, the event isn't valid in this state) is an expected failure: `transition()` returns `Result<State, Refused>`, with the event, the current state and the reasons to show the user. A failing hook or a concurrent write is a defect and still throws. Chain steps with `andThen()`; it stops at the first refusal, but steps already applied stay applied, so wrap steps that must happen together in a transaction. See `examples/state-machine.php` (uses `nandordudas/state-machine`).
