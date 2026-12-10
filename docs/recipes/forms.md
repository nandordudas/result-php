# Form validation & controllers

A layered signup flow: **validation → service → HTTP controller**. Each layer adds its own failure modes, and the controller maps every one of them to a status code.

## Highlights

- Validators return `Result<T, InvalidField>`. `validate_signup()` runs all three and collects **every** invalid field into one `InvalidFields` error with `partition()`, the way a form wants them. The `isOk() && …` check comes first because it keeps each field's own type; `partition()`'s values would widen to `string|int`. Its errors keep their keys, hence `array_values()`.
- The service returns early with `if ($r->isErr()) { return $r; }`. Use `isErr()`, not `instanceof Err`: the method narrows to `Ok<T>` and keeps `->value` typed (see [Static analysis](../guide/static-analysis.md)).
- Repository failures are exceptions from the database layer. `try_catch(…, unavailable(...))` turns a `RuntimeException` into an `Unavailable` error and rethrows anything else.
- `emailExists()` is only a fast path: another request can register the same email between the check and the insert. The unique index is the real guard, so the insert's `DuplicateEmail` also becomes `EmailTaken` (the second 409 below) instead of a 503.
- The error type, `InvalidFields|EmailTaken|Unavailable`, is in the signature. The controller's `match (true)` covers each class, and PHPStan reports an arm that's missing.
- `#[\SensitiveParameter]` keeps the password out of stack traces, and `#[\NoDiscard]` on each Result-returning function makes an ignored failure a warning.

## Output

```text
201 {"id":1}
409 {"error":"email already registered"}
422 {"errors":[{"field":"email","reason":"must be an email address"},{"field":"password","reason":"must be at least 12 characters"},{"field":"age","reason":"must be an integer ≥ 18"}]}
409 {"error":"email already registered"}
503 {"error":"try again later"}
```

## Source

[`examples/signup.php`](https://github.com/plumberphp/result-php/blob/main/examples/signup.php), run in CI by `tests/ExamplesTest.php`:

<<< @/../examples/signup.php
