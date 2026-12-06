# Coming from result-ts

The design rules are the same: expected failure → `Err`, defect → `throw`, and nothing catches by accident. The surface follows PHP's idioms.

| result-ts | result-php | Note |
| --- | --- | --- |
| `ok(v)`, `err(e)` | `ok($v)`, `err($e)` | namespaced functions |
| `r.ok` / `if (r.ok)` | `$r->isOk()` / `$r->isErr()` | narrows for PHPStan and Mago |
| `r.value`, `r.error` | `$r->value`, `$r->error` | after narrowing |
| `map`, `mapErr`, `andThen`, `orElse`, `inspect`, `inspectErr` | same | `#[\NoDiscard]` on transformations |
| `match({ ok, err })` | `match(ok: …, err: …)` | named arguments |
| `unwrap`, `expect`, `unwrapErr`, `unwrapOr`, `unwrapOrElse` | same | `Exception\UnwrapError extends \Error`, `$cause` |
| `Result.try(f, onThrow)` | `try_catch($f, $onThrow)` | `try` is reserved; catches `\Exception` only |
| `Result.gen(function* () { const x = yield* r })` | `gen(function () { $x = yield from $r->bind(); })` | `bind()`: see [Generators](./generators.md) |
| `Result.genAsync`, `fromAsync`, `ResultPromise` | n/a | PHP has no promises in core; use `gen()` inside your async runtime's fibers |
| `using` / `await using` | `finally` | runs on early exit |
| `{ type: 'NotFound' }` tags | enum cases, classes | the tag is the type |
| `catchTag('NotFound', f)` | `catch(NotFound::class, $f)`, `catch(Error::Case, $f)` | like a `catch` clause; the handled case is not removed from `E` |
| `matchTag(e, {...})` | native `match` | exhaustive for enums |
| `Result.all` | `all()` | keeps keys, accepts any iterable |
| `Result.assertOk` / `assertErr` | `assert_ok()` / `assert_err()` | `@phpstan-assert` |
| `toJSON` / `Result.fromJSON` / `isResultJSON` | `toArray()`, `json_encode` / `from_array` / `is_result_array` | arrays are PHP's plain form |
| `wrap`, `wrapAsync` | n/a | write `fn (...$a) => try_catch(fn () => $f(...$a))` |
| `Symbol.for('result-ts.Result@1')` brand | n/a | `instanceof` already works across Composer installs |
| `OkOf<typeof f>` / `ErrOf<…>` | n/a | PHPStan has no type-level function inference |
