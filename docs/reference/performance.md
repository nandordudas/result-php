# Performance

Measured with `composer bench` ([PHPBench](https://github.com/phpbench/phpbench), `bench/`): PHP 8.5.13, OPcache on, JIT off (PHP's default), Apple M5. Each number is the mode of 10 iterations (relative standard deviation under 3.5%), divided by the operations one revolution runs (100 failures, 100 requests, …), so every figure is per operation. `phpbench.json` turns pcov and Xdebug off, because an active coverage driver roughly doubles every figure. Absolute numbers vary by machine. The ratios are what matter.

## Expected failures: an exception's cost depends on the stack

PHP captures the backtrace when an exception is **constructed**, and it captures the whole call stack, not just the frames up to the `catch`. Code inside a framework (router, middleware, controller, service) typically runs 30 to 60 frames deep. The benchmarks run each case below a given number of extra frames.

| Per expected failure          | depth 0 | depth 25 | depth 50 |
| ----------------------------- | ------- | -------- | -------- |
| `throw` + `catch`             | 0.26 µs | 1.22 µs  | 2.15 µs  |
| `return err(Enum::Case)`      | 0.07 µs | 0.07 µs  | 0.08 µs  |
| **`err()` is faster by**      | **3.7×**| **16×**  | **28×**  |

At shallow depth PHP exceptions are cheap (in V8, [result-ts](https://nandordudas.github.io/result-ts/reference/performance) measures ~40× even there), but their cost grows linearly with the stack. An `Err`'s does not.

The same goes for the error payload. An exception builds its trace even if it is never thrown:

| Building an `Err`               | depth 0 | depth 25 | depth 50 |
| ------------------------------- | ------- | -------- | -------- |
| `err(new Exception(…))`         | 0.22 µs | 1.30 µs  | 2.44 µs  |
| `err(ParseError::NotAnInteger)` | 0.04 µs | 0.05 µs  | 0.05 µs  |

Use an enum case or a small readonly class as the error, as in [Errors: enums and classes](../guide/errors.md).

## The success path: what a Result costs

| Parse `'21'`, then `* 2 + 1`          | per call |
| ------------------------------------- | -------- |
| plain code, no Result                 | 0.03 µs  |
| `->andThen(fn => ok(…))`              | 0.17 µs  |
| `->map(…)->map(…)`                    | 0.25 µs  |

Each step allocates an object and usually a closure: roughly 0.05 to 0.1 µs. That's noise next to I/O (a database round trip is hundreds of µs), but it's measurable in a tight CPU-bound loop.

| Two steps that can fail       | per call |
| ----------------------------- | -------- |
| manual `if ($r->isErr())`     | 0.22 µs  |
| `andThen`                     | 0.31 µs  |
| `gen()`                       | 0.41 µs  |

`gen()` costs about 1.8× a manual check for two steps (in V8 the gap is ~10×). Use it for clarity. In a hot loop, switch to manual checks.

With more steps the picture changes, because nested `andThen` closures cost more per step than `gen()`'s generator, which is paid once:

| Steps that can fail, summed   | 2 steps | 8 steps | 32 steps |
| ----------------------------- | ------- | ------- | -------- |
| manual `if ($r->isErr())`     | 0.21 µs | 0.65 µs | 2.38 µs  |
| `andThen(… ->map(…))`         | 0.54 µs | 1.95 µs | 7.60 µs  |
| `gen()`                       | 0.43 µs | 1.08 µs | 3.70 µs  |

All three grow linearly. Past a few steps `gen()` is cheaper than an `andThen` chain, and about 1.6× a manual check.

## A realistic handler

A request handler decodes a JSON body, validates three fields and computes a total. Half of the invalid requests are malformed JSON, half have an invalid field. Every style runs the same checks and builds the same object. The **no-throw** style is the manual style with `json_decode()` without `JSON_THROW_ON_ERROR`, reading `json_last_error()` instead of wrapping the call in `try_catch()`.

Per request, at depth 50 (inside a framework):

| Style                                   | 0% invalid | 10% invalid | 50% invalid |
| --------------------------------------- | ---------- | ----------- | ----------- |
| `throw` / `catch`                       | 0.34 µs    | 0.57 µs     | 1.43 µs     |
| Result: `andThen`                       | 0.72 µs    | 0.84 µs     | 1.27 µs     |
| Result: manual `if ($r->isErr())`       | 0.65 µs    | 0.77 µs     | 1.17 µs     |
| Result: `gen()`                         | 0.90 µs    | 1.00 µs     | 1.43 µs     |
| **Result: no-throw decoding**           | 0.47 µs    | **0.45 µs** | **0.37 µs** |

At depth 0, throwing (0.33, 0.36 and 0.47 µs) stays ahead of every `try_catch()` style at every failure rate, and the no-throw style overtakes it only at 50% (0.37 µs).

- **When nothing fails, throwing is fastest.** A Result adds about 0.3 to 0.4 µs per request, and `try_catch()` is about half of it: wrapping one call that doesn't throw costs 0.14 µs (two closures and a `try`), against a plain `try` block:

  | Decode JSON that is valid    | per call |
  | ---------------------------- | -------- |
  | `try { json_decode(…) }`     | 0.15 µs  |
  | `try_catch(fn () => json_decode(…), …)` | 0.29 µs  |

- **`try_catch()` doesn't make an exception cheaper.** It turns an exception into a value after PHP has already paid for the trace. In the table, the `try_catch()` styles still slow down as failures rise, because the malformed-JSON half throws inside `json_decode()`.
- **A Result all the way down is flat.** Without a throw anywhere, failures are cheaper than successes. The no-throw handler beats throwing once about 10% of requests fail inside a framework, and is 3.8× faster at 50%.

So, if a library offers a non-throwing API (`json_decode()` with `json_last_error()`, `json_validate()`, `filter_var()`, `DateTimeImmutable::createFromFormat()` returning `false`), return an `Err` from it directly. Keep `try_catch()` for code that only throws.

All of it is microseconds. Choose Result for the checked failure types. Performance doesn't argue against it, and for endpoints where failures are common (validation, parsing, user input) it argues for it.

## Narrowing and collections

| Count the `Ok`s among 64 results | per call |
| -------------------------------- | -------- |
| `$r instanceof Ok`               | 0.50 µs  |
| `$r->isOk()`                     | 0.93 µs  |

`instanceof` skips a method call, so it's ~1.8× faster. But PHPStan narrows `instanceof Ok` to `Ok<mixed>`: the `T` is lost, and `->value` is `mixed`. `isOk()` / `isErr()` narrow to `Ok<T>` / `Err<E>`. Use `instanceof` only in a hot loop that doesn't read the value, as here.

| Collect 1 000 `Ok`s                 | per call |
| ----------------------------------- | -------- |
| `all($results)`                     | 15.1 µs  |
| manual loop with `unwrap()`         | 21.0 µs  |

## Running them

```sh
composer bench                                   # every benchmark
composer bench -- bench/FailurePathBench.php     # one file
composer bench -- --filter=benchReturnErr        # one subject
```

The benchmarks run locally, not in CI: timings on shared runners are too noisy to gate on.
