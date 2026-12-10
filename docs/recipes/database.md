# Database layer

A small PDO layer with a typed API: the signatures say which failures to expect. A missing row is `RowNotFound`, a duplicate key is `ConstraintViolation`, and a transaction commits only an `Ok`. A broken query or a lost connection still throws.

## Highlights

- **Expected failures are values.** `fetchOne()` returns `Result<Row, RowNotFound>`. `execute()` returns `Result<int, ConstraintViolation>`, mapped from SQLSTATE class 23 (unique, foreign key, not null, check), which works the same on MySQL, PostgreSQL and SQLite. Every other `PDOException` keeps propagating.
- **Transactions can't leak.** `transaction()` takes `callable(DatabaseInterface): Result<T, E>` and returns that `Result`. It commits only an `Ok` and rolls back in a `finally` block on an `Err` **and** on any exception. Nesting is a `LogicException`.
- **No `mixed` in the application.** A `Row` has typed getters: `$row->string('name')`, `$row->int('n')`. A missing or wrong-typed column is a schema mismatch, so it throws instead of becoming an `Err`.
- **Settings are injected.** `DatabaseConfig` holds the DSN and credentials (the password is `#[\SensitiveParameter]`). `mysqlFromEnvironment()` returns `Result<self, MissingSetting>` instead of reading `getenv()` inside `connect()`. The connection opens lazily, on the first query.
- **`#[\NoDiscard]`** on every query method. Dropping `execute()`'s `Result` would hide a constraint violation, so ignoring it on purpose takes `(void)`.
- **`CachedDatabase`** decorates any `DatabaseInterface` with the part of PSR-16 it needs. A cached "not found" is a hit too: a `CacheMiss` enum case marks a miss, not `null`. Writes don't guess from the SQL text or clear the whole store. `execute()` and a committed transaction replace a random generation token that is part of every key (random, so two processes invalidating at once can't collide the way a read-increment-write counter would), so stale entries are never read again and expire on their own.

## Errors and rows

<<< @/../examples/database.php#errors

<<< @/../examples/database.php#row

## The contract

<<< @/../examples/database.php#contracts

## Transaction and queries

<<< @/../examples/database.php#database

## Usage

<<< @/../examples/database.php#usage

## Output

```text
mysql config: DB_USERNAME is not set
connected before first query: no
registered Ada as #1
registered Grace as #2
rejected Ada again: constraint violation (SQLSTATE 23000)
rows: users 2, audit 2
rows: users 2, audit 2 (cache hits: 1)
found Grace (cache hits: 1)
no user nobody@example.com (cache hits: 1)
no user nobody@example.com (cache hits: 2)
exception propagated: bug in the middle of a transaction
rows: users 2, audit 2 (the delete was rolled back)
```

The duplicate registration rolled back, so the audit table still has two rows. The second "no user" was a cache hit. The exception thrown in the middle of a transaction reached the caller, and the `DELETE` before it was rolled back.

## Source

[`examples/database.php`](https://github.com/plumberphp/result-php/blob/main/examples/database.php), run in CI against an in-memory SQLite database. It includes the configuration and the cache decorator:

<<< @/../examples/database.php
