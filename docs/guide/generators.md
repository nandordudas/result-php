# Generators: `gen()` and `bind()`

A chain of `andThen` calls gets hard to read once later steps need earlier values. `gen()` lets you write the steps one after another:

<<< @/../examples/transfer.php#transfer

The full file runs in CI: [`examples/transfer.php`](https://github.com/plumberphp/result-php/blob/main/examples/transfer.php).

## How it works

<ArchifyDiagram name="gen" title="gen(): how one call runs" :height="560" />

- `$result->bind()` is a tiny generator. On an `Ok` it yields nothing and returns the value, so `yield from` evaluates to it. On an `Err` it yields the `Err` itself.
- `gen()` runs the body. If the body finishes, its returned `Result` is the answer. If it yields an `Err`, `gen()` stops there and returns that `Err`.
- The error type is the union of every `bind()`'s error plus the returned result's error.

Why `bind()` and not `yield from $result`? `yield from` on an `IteratorAggregate` discards the inner generator's return value, so the value would be lost. The name comes from Kotlin Arrow's `bind()`.

## Early exit and cleanup

On early exit, `gen()` destroys the generator before it returns. PHP then runs the body's pending `finally` blocks:

```php
return gen(static function () use ($db): Generator {
    $tx = $db->begin();
    try {
        $user = yield from find_user($tx, $id)->bind();   // Err → finally runs, then gen() returns
        $tx->commit();
        return ok($user);
    } finally {
        $tx->rollBackUnlessCommitted();
    }
});
```

A `yield` inside such a `finally` block makes PHP throw. Don't yield while cleaning up.

## Rules

- Yield only through `yield from $result->bind()`. A plain `yield` of anything but an `Err` throws `GeneratorError` (an `\Error`), because it's a bug. (`yield $err` happens to stop the body like `bind()` does, but don't rely on it.)
- The body returns a `Result`, not a bare value.
- Exceptions are not caught. A throw inside the body propagates out of `gen()`.

## Types

PHPStan infers `T` and `E` from the body. Mago doesn't infer a closure's generator types, so give the closure a `@return Generator<int, Err<E>, mixed, Result<T, F>>` docblock (`Ok<T>` / `Err<F>` work too).
