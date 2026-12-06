# HTTP client

A client where every failure mode is an error class in the signature: network, timeout, HTTP status, invalid JSON and decoding. A generic `with_retry()` retries only what is transient.

<ArchifyDiagram name="http" title="HTTP client: every failure is an Err" :height="640" />

## Highlights

- `Transport` is the seam to your HTTP stack (curl, a PSR-18 client, `file_get_contents()` with a stream context). The example plugs in a scripted transport so it runs offline.
- `get_json()` maps the transport's exception to `Timeout` or `NetworkError` with `try_catch()`, turns a non-2xx status into `HttpStatus`, and decodes **without** `JSON_THROW_ON_ERROR`, so invalid JSON is a value and no exception trace is built (see [Performance](../reference/performance.md)).
- `decode_user()` turns `mixed` JSON into a typed `User` with one `match (true)`. Each failed check names the JSON path.
- `get_user()` chains decoding onto the request with `andThen()`: `Result<User, NetworkError|Timeout|HttpStatus|InvalidJson|DecodeError>`.
- `with_retry()` is generic over the error type. The policy, `is_transient()`, is a plain predicate over the error classes: network failures, timeouts, 5xx and 429.

## Output

```text
user 1
  GET https://api.test/users/1 → 503
  retry in 100 ms
  GET https://api.test/users/1 → timed out
  retry in 200 ms
  GET https://api.test/users/1 → 200
  ok: Ada
user 2
  GET https://api.test/users/2 → 404
  failed: HTTP 404
user 3
  GET https://api.test/users/3 → 200
  failed: invalid JSON (Syntax error)
user 4
  GET https://api.test/users/4 → 200
  failed: $.id must be int
```

## Source

[`examples/http-client.php`](https://github.com/nandordudas/result-php/blob/main/examples/http-client.php), run in CI by `tests/ExamplesTest.php`:

<<< @/../examples/http-client.php
