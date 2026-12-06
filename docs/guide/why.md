# Why Result

A `@throws` tag is not checked, and an exception doesn't appear in the return type. A caller learns about it in production. A `Result<T, E>` puts the failure in the signature, so the analyzer makes every caller deal with it.

## Expected failures vs. defects

This is the rule the whole library follows:

| | Examples | Becomes |
| --- | --- | --- |
| **Expected failure**: part of the domain, the caller can act on it | invalid input, not found, insufficient funds, a timeout | `Err` |
| **Defect**: a bug or a broken invariant | `TypeError`, a null where none can be, a failed assertion | `throw` |

So:

- `try_catch()` catches `\Exception` only. An `\Error` (`TypeError`, `ValueError`, `UnwrapError`, `GeneratorError`) is a defect and propagates. Map the exceptions you expect in `$onThrow` and rethrow the rest:
  ```php
  try_catch($f, static fn(Exception $e): ConfigError => $e instanceof JsonException ? ConfigError::InvalidJson : throw $e);
  ```
- `gen()`, `all()` and the methods never catch anything.
- `unwrap()` on an `Err` throws `UnwrapError`, an `\Error`: reaching it means the code was wrong about which case it had. The error is in `$cause`.

## What you get

- Errors are values. Enum cases and small readonly classes describe them precisely (see [Errors](./errors.md)).
- Steps compose: `map`, `andThen` and `orElse` chain with no `try` blocks in between.
- There are no stack traces for expected failures. Creating an `Err` costs the same as creating any small object, while an exception's cost grows with the call stack: at 50 frames deep, returning an `Err` is ~28× faster than throwing (see [Performance](../reference/performance.md)).
- `#[\NoDiscard]` on every transformation, so a forgotten result is a warning.
