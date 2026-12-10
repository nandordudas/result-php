# File management

PHP's filesystem functions don't throw: they return `false` and raise a warning. One helper turns that into an `Err` carrying the warning's text, and the operations on top return error classes.

## Highlights

- `fs()` runs one filesystem call under a temporary error handler. `false` becomes `Err(new IoFailed($path, $warning))`, and nothing is printed. The handler is restored in `finally`.
- `read_text()` checks for the file first, so a missing file is `NotFound`, not a generic I/O error.
- `write_atomic()` writes to a temporary file and renames it over the target, so readers see the old content or the new content, never half a file. A `finally` block removes the temporary file on every path except success.
- `copy_new()` refuses to overwrite (`AlreadyExists`) and chains the read and the write with `andThen()`. Its existence check isn't atomic: when another process may create the target concurrently, use `fopen($to, 'x')` or `link()` instead of the final `rename()`.

## Output

```text
write a.txt: 5 bytes
copy a → b: 5 bytes
copy a → b: already exists: b.txt
read b.txt: "hello"
read c.txt: not found: c.txt
write into missing dir: I/O failed: d.txt
files left: a.txt, b.txt
```

The failed write into a missing directory left no temporary file behind.

## Source

[`examples/files.php`](https://github.com/plumberphp/result-php/blob/main/examples/files.php), run in CI by `tests/ExamplesTest.php`:

<<< @/../examples/files.php
