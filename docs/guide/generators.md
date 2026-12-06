# Generators: `gen()` and `bind()`

A chain of `andThen` calls gets hard to read once later steps need earlier values. `gen()` lets you write the steps one after another:

```php
use function NandorDudas\Result\{gen, ok};

/** @return Result<Receipt, AccountNotFound|InsufficientFunds> */
function transfer(Bank $bank, string $from, string $to, int $amount): Result
{
    return gen(
        /** @return Generator<int, Err<AccountNotFound|InsufficientFunds>, mixed, Ok<Receipt>> */
        static function () use ($bank, $from, $to, $amount): Generator {
            $source = yield from $bank->balance($from)->bind();
            $target = yield from $bank->balance($to)->bind();
            $remaining = yield from debit($source, $amount)->bind();

            $bank->save($from, $remaining);
            $bank->save($to, $target + $amount);

            return ok(new Receipt($from, $to, $amount));
        },
    );
}
```

## How it works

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

- Yield only through `yield from $result->bind()`. A plain `yield` gives a `LogicException`, because it's a bug.
- The body returns a `Result`, not a bare value.
- Exceptions are not caught. A throw inside the body propagates out of `gen()`.

## Types

PHPStan infers `T` and `E` from the body. Mago doesn't infer a closure's generator types, so give the closure a `@return Generator<int, Err<E>, mixed, Result<T, F>>` docblock (`Ok<T>` / `Err<F>` work too).
