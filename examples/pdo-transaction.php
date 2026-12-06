<?php

declare(strict_types=1);

// Database transaction with PDO: Ok commits, Err rolls back, and an exception rolls back and keeps
// propagating. The transfer runs several dependent steps, the case gen() is made for.
// Run: php examples/pdo-transaction.php

namespace NandorDudas\Result\Examples\Transaction;

use Generator;
use LogicException;
use NandorDudas\Result\Err;
use NandorDudas\Result\Ok;
use NandorDudas\Result\Result;
use PDO;
use PDOStatement;

use function NandorDudas\Result\err;
use function NandorDudas\Result\gen;
use function NandorDudas\Result\ok;

require_once __DIR__ . '/../vendor/autoload.php';

// #region in-transaction
/**
 * Runs `$work` in a transaction. Only an Ok commits; an Err or an exception rolls back.
 *
 * @template T
 * @template E
 *
 * @param callable(): Result<T, E> $work
 *
 * @return Result<T, E>
 */
function in_transaction(PDO $db, callable $work): Result
{
    $db->beginTransaction();
    $committed = false;
    try {
        $result = $work();
        if ($result instanceof Ok) {
            $db->commit();
            $committed = true;
        }

        return $result;
    } finally {
        if (!$committed) {
            $db->rollBack();
        }
    }
}

// #endregion in-transaction

// #region transfer
final readonly class AccountNotFound
{
    public function __construct(
        public string $id,
    ) {}
}

final readonly class InsufficientFunds
{
    public function __construct(
        public string $id,
        public int $amount,
    ) {}
}

/**
 * @param list<int|string> $params
 */
function run(PDO $db, string $sql, array $params): PDOStatement
{
    // PDO throws on SQL errors (ERRMODE_EXCEPTION is the default): those are defects, not Errs.
    $statement = $db->prepare($sql);
    if ($statement === false) {
        throw new LogicException("can't prepare: {$sql}");
    }

    $statement->execute($params);

    return $statement;
}

/**
 * @return Result<null, AccountNotFound>
 */
function account_exists(PDO $db, string $id): Result
{
    $found = run($db, sql: 'SELECT 1 FROM accounts WHERE id = ?', params: [$id])->fetchColumn() !== false;

    return $found ? ok() : err(new AccountNotFound($id));
}

/**
 * @return Result<string, AccountNotFound|InsufficientFunds>
 */
function transfer(PDO $db, string $from, string $to, int $amount): Result
{
    return in_transaction($db, static fn(): Result => gen(
        /** @return Generator<int, Err<AccountNotFound|InsufficientFunds>, mixed, Result<string, InsufficientFunds>> */
        static function () use ($db, $from, $to, $amount): Generator {
            yield from account_exists($db, $from)->bind();
            yield from account_exists($db, $to)->bind();

            run($db, sql: 'UPDATE accounts SET balance = balance + ? WHERE id = ?', params: [$amount, $to]);
            // The debit only succeeds if the balance covers it. If not, the Err rolls back the credit above.
            $debited = run(
                $db,
                sql: 'UPDATE accounts SET balance = balance - ? WHERE id = ? AND balance >= ?',
                params: [$amount, $from, $amount],
            )->rowCount();

            return $debited === 1 ? ok("sent {$amount}") : err(new InsufficientFunds($from, $amount));
        },
    ));
}

// #endregion transfer

$db = new PDO('sqlite::memory:');
$db->exec('CREATE TABLE accounts (id TEXT PRIMARY KEY, balance INTEGER NOT NULL)');
$db->exec("INSERT INTO accounts VALUES ('alice', 100), ('bob', 20)");

function balances(PDO $db): string
{
    /** @var array<string, int> $balances */
    $balances = run($db, sql: 'SELECT id, balance FROM accounts ORDER BY id', params: [])->fetchAll(
        PDO::FETCH_KEY_PAIR,
    );
    $rows = [];
    foreach ($balances as $id => $balance) {
        $rows[] = "{$id} {$balance}";
    }

    return implode(', ', $rows);
}

foreach ([
    ['alice', 'bob',   30],
    ['alice', 'carol', 10],
    ['bob',   'alice', 500],
] as [$from, $to, $amount]) {
    echo
        transfer($db, $from, $to, $amount)->match(
            ok: static fn(string $receipt): string => $receipt,
            err: static fn(AccountNotFound|InsufficientFunds $e): string => match (true) {
                $e instanceof AccountNotFound => "no account {$e->id}",
                $e instanceof InsufficientFunds => "{$e->id} can't send {$e->amount}",
            },
        ),
        ' → ',
        balances($db),
        PHP_EOL;
}
