# Getting started

```sh
composer require nandordudas/result-php
```

PHP ≥ 8.5. There are no runtime dependencies.

## A function that can fail

Return a `Result` and put both types in the docblock:

```php
use NandorDudas\Result\Result;
use function NandorDudas\Result\{err, ok};

/** @return Result<int, NotFound> */
function find_user_id(string $name): Result
{
    return $name === '' ? err(new NotFound('empty name')) : ok(strlen($name));
}
```

`ok($value)` returns `Ok<T>` and `err($error)` returns `Err<E>`. Both implement `Result<T, E>`.

## Using the result

Every method works on the unnarrowed `Result`:

```php
$label = find_user_id($name)
    ->map(static fn(int $id): string => "user #{$id}")
    ->unwrapOr('guest');
```

To get at the value, narrow it the way you would with any type check:

```php
$result = find_user_id($name);
if ($result->isOk()) {
    echo $result->value;   // Ok<int>: PHPStan and Mago know $value is int
} else {
    log_error($result->error);
}
```

Or handle both cases in one expression:

```php
echo $result->match(
    ok: static fn(int $id): string => "found {$id}",
    err: static fn(NotFound $e): string => $e->getMessage(),
);
```

## A complete example

Wrap throwing code with `try_catch`, chain the steps that can fail, recover from one error with `catch`, and handle both outcomes:

<<< @/../examples/parse-config.php#parse

<<< @/../examples/parse-config.php#handle

This prints:

```text
listening on 8080
invalid config: InvalidJson
listening on 3000
invalid config: PortOutOfRange
```

The file is [`examples/parse-config.php`](https://github.com/nandordudas/result-php/blob/main/examples/parse-config.php). `tests/ExamplesTest.php` runs it in CI and compares the output, so this page can't drift from the library.

## Next

- [Why Result](./why.md): which failures become `Err`
- [Errors](./errors.md): enums, classes and `catch`
- [Generators](./generators.md): `gen()` and `bind()`
- [API reference](../reference/api.md)
