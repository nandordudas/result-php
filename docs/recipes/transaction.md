# Database transaction

A money transfer with PDO. `in_transaction()` bridges transactions to Results: **Ok commits, Err rolls back**, and an exception rolls back and keeps propagating.

<ArchifyDiagram name="transaction" title="PDO transaction: Ok commits, Err rolls back" :height="720" />

## Highlights

- `in_transaction()` is generic: `Result<T, E>` in, `Result<T, E>` out. It commits only on `Ok`; a `finally` block rolls back on an `Err` **and** on an exception, so a defect never leaves a transaction open.
- The transfer has several dependent steps, the case [`gen()`](../guide/generators.md) is made for: each `yield from $result->bind()` stops at the first `Err`.
- The debit is a conditional `UPDATE … WHERE balance >= ?`. If it matches no row, the transfer returns `InsufficientFunds`, and the rollback undoes the credit made just before. No balance is read and then written, so concurrent transfers can't overdraw.
- SQL errors stay exceptions (PDO's default `ERRMODE_EXCEPTION`): a broken query is a defect, not an expected failure.

## Output

```text
sent 30 → alice 70, bob 50
no account carol → alice 70, bob 50
bob can't send 500 → alice 70, bob 50
exception propagated: SQLSTATE[HY000]: General error: 1 no such table: ledger
```

The failed transfers changed nothing: bob's credit to alice was rolled back. The last line is work that ended the transaction itself and then threw: `in_transaction()` only rolls back while a transaction is open, so the original exception isn't replaced by `rollBack()`'s own error.

For a whole database layer built on the same rule (typed rows, constraint violations as `Err`s, a cache), see [Database layer](database.md).

## Source

[`examples/pdo-transaction.php`](https://github.com/plumberphp/result-php/blob/main/examples/pdo-transaction.php), run in CI against an in-memory SQLite database:

<<< @/../examples/pdo-transaction.php
