# Recipes (PHP 7.2)

Condensed from the PHP 8.5 library's runnable `examples/` and rewritten for 7.2: closures instead of arrow functions, `instanceof` chains instead of `match`, final error classes instead of enums.

## HTTP client: typed failures, retry only what's transient

```php
/** @return Result<mixed, NetworkError|Timeout|HttpStatus|InvalidJson> */
function get_json(Transport $transport, string $url, float $timeout = 5.0): Result
{
    $response = try_catch(
        static function () use ($transport, $url, $timeout): Response {
            return $transport->get($url, $timeout);
        },
        /** @return NetworkError|Timeout */
        static function (Exception $e) use ($url, $timeout) {
            if ($e instanceof TransportFailed && $e->timedOut) {
                return new Timeout($url, $timeout);
            }
            if ($e instanceof TransportFailed) {
                return new NetworkError($url);
            }

            throw $e;
        }
    );
    if ($response->isErr()) {
        return $response;
    }

    $status = $response->value->status;
    if ($status < 200 || $status > 299) {
        return err(new HttpStatus($url, $status));
    }

    // A decode failure is a value, no exception trace (JSON_THROW_ON_ERROR is 7.3+ anyway).
    $data = json_decode($response->value->body, true);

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

Retry on a predicate over error types (network, timeout, 5xx, 429), never over messages:

```php
$isRetryable = static function ($e): bool {
    return $e instanceof NetworkError
        || $e instanceof Timeout
        || ($e instanceof HttpStatus && ($e->status >= 500 || $e->status === 429));
};
```

## PDO transaction: Ok commits, Err rolls back

```php
/**
 * @template T
 * @template E
 * @param callable(): Result<T, E> $work
 * @return Result<T, E>
 */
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
        if (!$committed) {
            $db->rollBack();   // on an Err and on any exception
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

$text = fs($path, static function () use ($path) {
    return file_get_contents($path);
});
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

    $errors = [];
    foreach ([$email, $password] as $field) {
        if ($field->isErr()) {
            $errors[] = $field->error;
        }
    }

    return err(new InvalidFields($errors));
}

function signup_handler(UserRepository $users, array $body): HttpResponse
{
    return signup($users, $body)->match(
        static function (int $id): HttpResponse {
            return new HttpResponse(201, ['id' => $id]);
        },
        /** @param InvalidFields|EmailTaken|Unavailable $e */
        static function ($e): HttpResponse {
            if ($e instanceof InvalidFields) {
                return new HttpResponse(422, ['errors' => $e->fields]);
            }
            if ($e instanceof EmailTaken) {
                return new HttpResponse(409, ['error' => 'email already registered']);
            }
            if ($e instanceof Unavailable) {
                return new HttpResponse(503, ['error' => 'try again later']);
            }

            throw new \Error('Unhandled signup error ' . get_class($e));
        }
    );
}
```

`all()` stops at the first `Err`: use it when one failure is enough, the loop above when the user needs every field.

## Queues, caches, worker processes: Results as JSON

Error objects encode as their public properties (a data-less class becomes `{}`), so send a string code and map it back on receipt.

Producer / worker:

```php
$reply = resize($job)->mapErr(static function (ResizeError $e): string {
    return $e->code();   // 'too_large', 'unsupported_format', …
});

echo json_encode($reply), PHP_EOL;   // {"ok":false,"error":"too_large"}
```

Consumer (untrusted input):

```php
const RESIZE_ERRORS = ['too_large' => TooLarge::class, 'unsupported_format' => UnsupportedFormat::class];

/** @return Result<Thumbnail, ResizeError|MalformedReply> */
function read_reply(string $line): Result
{
    $data = json_decode($line, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_result_array($data)) {
        return err(new MalformedReply('not a Result'));
    }

    $reply = from_array($data);
    if ($reply->isErr()) {
        $code = $reply->error;
        if (is_string($code) && isset(RESIZE_ERRORS[$code])) {
            $class = RESIZE_ERRORS[$code];

            return err(new $class());
        }

        return err(new MalformedReply('unknown error'));
    }

    return thumbnail($reply->value);   // validates the value's shape
}
```

## State machines

A refused event (a guard said no, the event isn't valid in this state) is an expected failure: `transition()` returns `Result<State, Refused>`, with the event, the current state and the reasons to show the user. A failing hook or a concurrent write is a defect and still throws. Chain steps with `andThen()`; it stops at the first refusal, but steps already applied stay applied, so wrap steps that must happen together in a transaction.
