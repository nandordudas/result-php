# Migrating throwing code to Result

Migrate edge-first, one call path at a time. Leave the rest of the codebase throwing until it's its turn.

## Steps

1. **Pick one call path** (one endpoint, command or job). List every failure it can produce today, including those hidden in callees: `throw`, `false` returns with a warning (filesystem, `json_decode` without `JSON_THROW_ON_ERROR`), and `null` returns that mean "not found".
2. **Classify each failure** as expected (becomes an error type) or a defect (keeps throwing). If a caller could reasonably react differently to it, it's expected. A broken query, a lost connection the app can't recover from, a wrong-typed column: defects.
3. **Define the error types** next to the function: an enum for cases without data, a `final readonly class` per case with data. Put the union in `@return Result<T, A|B>`.
4. **Convert the innermost function first.** Replace `throw new XException(…)` on expected paths with `return err(new X(…))`, and `return $value` with `return ok($value)`.
5. **Wrap third-party throwing calls once** with `try_catch($f, $onThrow)`, mapping the known exception classes and rethrowing the rest.
6. **Update callers** up to the boundary: `andThen` / early `isErr()` returns / `gen()`, then delete the `try`/`catch` blocks that handled those exceptions.
7. **At the boundary** (controller, CLI command, queue handler), handle with `match(ok:, err:)` and a native `match` over the error types.

Done when: the call path has no `throw` on expected failures, no `catch` that inspects exception classes or messages, its error union is visible in `@return`, and PHPStan and Mago pass.

## Before → after

Before:

```php
/** @throws CartEmpty|OutOfStock */
function checkout(Cart $cart, Inventory $inventory): Order
{
    if ($cart->items === []) {
        throw new CartEmpty();
    }

    foreach ($cart->items as $item) {
        if (!$inventory->has($item->sku, $item->quantity)) {
            throw new OutOfStock($item->sku);
        }
    }

    return Order::from($cart);
}

try {
    $order = checkout($cart, $inventory);
    return new JsonResponse(['id' => $order->id], 201);
} catch (CartEmpty) {
    return new JsonResponse(['error' => 'cart is empty'], 422);
} catch (OutOfStock $e) {
    return new JsonResponse(['error' => "{$e->sku} is out of stock"], 409);
}
```

After:

```php
enum CheckoutError { case CartEmpty; }

final readonly class OutOfStock
{
    public function __construct(public string $sku) {}
}

/** @return Result<Order, CheckoutError|OutOfStock> */
function checkout(Cart $cart, Inventory $inventory): Result
{
    if ($cart->items === []) {
        return err(CheckoutError::CartEmpty);
    }

    foreach ($cart->items as $item) {
        if (!$inventory->has($item->sku, $item->quantity)) {
            return err(new OutOfStock($item->sku));
        }
    }

    return ok(Order::from($cart));
}

return checkout($cart, $inventory)->match(
    ok: static fn(Order $o): JsonResponse => new JsonResponse(['id' => $o->id], 201),
    err: static fn(CheckoutError|OutOfStock $e): JsonResponse => match (true) {
        $e === CheckoutError::CartEmpty => new JsonResponse(['error' => 'cart is empty'], 422),
        $e instanceof OutOfStock => new JsonResponse(['error' => "{$e->sku} is out of stock"], 409),
    },
);
```

## `false` / `null` returns

```php
// Before: $user = $repo->find($id); if ($user === null) { … }
/** @return Result<User, UserNotFound> */
function find_user(Repository $repo, int $id): Result
{
    $user = $repo->find($id);

    return $user === null ? err(new UserNotFound($id)) : ok($user);
}
```

For PHP functions that return `false` and raise a warning (`file_get_contents`, `rename`, `mkdir`), wrap the call under a temporary `set_error_handler` that captures the message and restore it in `finally` (see the `fs()` helper in recipes).

## Common mistakes

- **Catching everything into one `Err`** (`try_catch($f, fn (Exception $e) => new Failed($e))`). Map known exception classes to precise types; let unknown ones throw.
- **Using exceptions as error values.** `err(new Exception(…))` builds a stack trace (2–5 µs at framework depth) and an untyped `E`. Use enum cases and readonly classes.
- **Wrapping `\Error`s.** `TypeError`, `ValueError`, `UnhandledMatchError` are bugs. `try_catch` already lets them through; don't catch them by hand.
- **`try`/`catch` around a Result-returning call.** It catches nothing expected anymore. Delete it.
- **Narrowing with `instanceof`.** Use `isOk()` / `isErr()`, or the analyzers lose the types.
- **Converting the whole codebase at once.** Convert one path; keep `expect()` or a throwing adapter at the seam with unconverted code.
