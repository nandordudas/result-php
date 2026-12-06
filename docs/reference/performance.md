# Performance

Measured with `composer bench` ([PHPBench](https://github.com/phpbench/phpbench), `bench/`): PHP 8.5.13, OPcache on, JIT off (PHP's default), Apple M5. Each number is the mode of 10 iterations, with a relative standard deviation under 3%. Absolute numbers vary by machine. The ratios are what matter.

## Expected failures: an exception's cost depends on the stack

PHP captures the backtrace when an exception is **constructed**, and it captures the whole call stack, not just the frames up to the `catch`. Code inside a framework (router, middleware, controller, service) typically runs 30 to 60 frames deep. The benchmarks run each case below a given number of extra frames.

| Per expected failure          | depth 0 | depth 25 | depth 50 |
| ----------------------------- | ------- | -------- | -------- |
| `throw` + `catch`             | 0.49 µs | 2.37 µs  | 4.14 µs  |
| `return err(Enum::Case)`      | 0.14 µs | 0.14 µs  | 0.15 µs  |
| **`err()` is faster by**      | **3.6×**| **17×**  | **28×**  |

At shallow depth PHP exceptions are cheap (in V8, [result-ts](https://nandordudas.github.io/result-ts/reference/performance) measures ~40× even there), but their cost grows linearly with the stack. An `Err`'s does not.

The same goes for the error payload. An exception builds its trace even if it is never thrown:

| Building an `Err`               | depth 0 | depth 25 | depth 50 |
| ------------------------------- | ------- | -------- | -------- |
| `err(new Exception(…))`         | 0.43 µs | 2.59 µs  | 4.63 µs  |
| `err(ParseError::NotAnInteger)` | 0.08 µs | 0.09 µs  | 0.10 µs  |

Use an enum case or a small readonly class as the error, as in [Errors: enums and classes](../guide/errors.md).

## The success path: what a Result costs

| Parse `'21'`, then `* 2 + 1`          | per call |
| ------------------------------------- | -------- |
| plain code, no Result                 | 0.05 µs  |
| `->andThen(fn => ok(…))`              | 0.35 µs  |
| `->map(…)->map(…)`                    | 0.48 µs  |

Each step allocates an object and usually a closure: roughly 0.1 to 0.2 µs. That's noise next to I/O (a database round trip is hundreds of µs), but it's measurable in a tight CPU-bound loop.

| Two steps that can fail       | per call |
| ----------------------------- | -------- |
| manual `if ($r->isErr())`     | 0.43 µs  |
| `andThen`                     | 0.60 µs  |
| `gen()`                       | 0.78 µs  |

`gen()` costs about 1.8× a manual check (in V8 the gap is ~10×). Use it for clarity. In a hot loop, switch to `andThen` or manual checks.

## A realistic handler

A request handler decodes a JSON body, validates three fields and computes a total. Half of the invalid requests are malformed JSON, half have an invalid field. Every style runs the same checks and builds the same object. The **no-throw** style is the manual style with `json_decode()` without `JSON_THROW_ON_ERROR`, reading `json_last_error()` instead of wrapping the call in `try_catch()`.

Per request, at depth 50 (inside a framework):

| Style                                   | 0% invalid | 10% invalid | 50% invalid |
| --------------------------------------- | ---------- | ----------- | ----------- |
| `throw` / `catch`                       | 0.64 µs    | 1.09 µs     | 2.76 µs     |
| Result: `andThen`                       | 1.41 µs    | 1.64 µs     | 2.45 µs     |
| Result: manual `if ($r->isErr())`       | 1.24 µs    | 1.51 µs     | 2.32 µs     |
| Result: `gen()`                         | 1.68 µs    | 1.95 µs     | 2.79 µs     |
| **Result: no-throw decoding**           | 0.89 µs    | **0.88 µs** | **0.72 µs** |

At depth 0, throwing (0.63, 0.69 and 0.88 µs) stays ahead of every `try_catch()` style at every failure rate, and the no-throw style overtakes it only at 50% (0.71 µs).

- **When nothing fails, throwing is fastest.** A Result adds about 0.6 µs per request, and `try_catch()` is most of it: wrapping one call costs two closures and a `try`.
- **`try_catch()` doesn't make an exception cheaper.** It turns an exception into a value after PHP has already paid for the trace. In the table, the `try_catch()` styles still slow down as failures rise, because the malformed-JSON half throws inside `json_decode()`.
- **A Result all the way down is flat.** Without a throw anywhere, failures are cheaper than successes. The no-throw handler beats throwing once about 10% of requests fail inside a framework, and is 3.8× faster at 50%.

So, if a library offers a non-throwing API (`json_decode()` with `json_last_error()`, `json_validate()`, `filter_var()`, `DateTimeImmutable::createFromFormat()` returning `false`), return an `Err` from it directly. Keep `try_catch()` for code that only throws.

All of it is microseconds. Choose Result for the checked failure types. Performance doesn't argue against it, and for endpoints where failures are common (validation, parsing, user input) it argues for it.

## Narrowing and collections

| Count the `Ok`s among 64 results | per call |
| -------------------------------- | -------- |
| `$r instanceof Ok`               | 1.01 µs  |
| `$r->isOk()`                     | 1.84 µs  |

`instanceof` skips a method call, so it's ~1.8× faster. But PHPStan narrows `instanceof Ok` to `Ok<mixed>`: the `T` is lost, and `->value` is `mixed`. `isOk()` / `isErr()` narrow to `Ok<T>` / `Err<E>`. Use `instanceof` only in a hot loop that doesn't read the value, as here.

| Collect 1 000 `Ok`s                 | per call |
| ----------------------------------- | -------- |
| `all($results)`                     | 28.7 µs  |
| manual loop with `unwrap()`         | 38.0 µs  |

## Running them

```sh
composer bench                                   # every benchmark
composer bench -- bench/FailurePathBench.php     # one file
composer bench -- --filter=benchReturnErr        # one subject
```

The benchmarks run locally, not in CI: timings on shared runners are too noisy to gate on.
