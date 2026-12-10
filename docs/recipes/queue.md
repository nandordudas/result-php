# Queues and worker processes

Results across a process boundary. A worker process answers each job with a `Result` serialized as JSON. The consumer checks the shape, rebuilds the `Result` and validates the payload, because anything arriving over a pipe or a queue is untrusted.

<ArchifyDiagram name="queue" title="Results across a worker process" :height="680" />

## Highlights

- `Result` implements `JsonSerializable`: `json_encode($result)` gives `{"ok":true,"value":…}` or `{"ok":false,"error":…}`.
- The error is a **backed** enum, which crosses JSON as its value. A pure enum or an object wouldn't survive the trip.
- `is_result_array()` checks the shape of untrusted input, and `from_array()` rebuilds the `Result`. Neither checks the payload: `ResizeError::tryFrom()` and `thumbnail()` do.
- The worker validates each job line too: `decode_job()` turns a malformed one into `ResizeError::MalformedJob`, so one bad message doesn't kill the worker.
- A corrupted reply becomes `MalformedReply` instead of a crash or a wrong value.
- The worker is the same file started with `--worker` through `proc_open()`. The pattern is the same for a Redis list, a database queue or a message broker.

## Output

```text
thumbnail 400×300
failed: unsupported_format
failed: too_large
failed: malformed_job
malformed reply: not a thumbnail
```

## Source

[`examples/queue.php`](https://github.com/plumberphp/result-php/blob/main/examples/queue.php), run in CI by `tests/ExamplesTest.php`:

<<< @/../examples/queue.php
