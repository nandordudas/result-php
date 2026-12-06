# Static analysis: PHPStan and Mago

The library is written for both analyzers and checked with both: PHPStan at `level: max` with the strict options, and Mago's linter and analyzer.

## What they understand

| Feature | PHPStan | Mago |
| --- | --- | --- |
| `Result<T, E>` generics, covariant | ✓ | ✓ |
| `isOk()` / `isErr()` narrowing to `Ok<T>` / `Err<E>` | ✓ | ✓ |
| `assert_ok($r)` / `assert_err($r)` narrowing | ✓ | ✓ |
| `map` / `andThen` / `orElse` / `match` inference | ✓ | ✓ |
| `catch` with an enum case or `class-string` | ✓ | ✓ |
| `gen()` closure inferred from the body | ✓ | needs a `@return Generator<…>` docblock |
| Discarded result (`#[\NoDiscard]`) | error (cannot be ignored) | `unused-method-call` |
| Sealed interface (`@phpstan-sealed Ok\|Err`) | ✓ | ✓ (`@psalm-inheritors`) |

## Recommended settings

PHPStan (`phpstan.neon`):

```yaml
parameters:
    level: max
    checkImplicitMixed: true          # catches values that lost their type
    checkBenevolentUnionTypes: true
```

Mago (`mago.toml`):

```toml
[analyzer]
find-unused-expressions = true        # discarded Result
```

## Type tests

[`tests/Types/ResultTypes.php`](https://github.com/nandordudas/result-php/blob/main/tests/Types/ResultTypes.php) holds compile-time tests: `assertType()` calls that PHPStan checks on every `composer analyze`. It's the counterpart of result-ts's `result.type-test.ts`. When you change a signature, update those expectations as well.
