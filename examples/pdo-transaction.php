<?php

declare(strict_types=1);

// Database transaction with PDO: Ok commits, Err rolls back, and an exception rolls back and keeps
// propagating. The transfer runs several dependent steps, the case gen() is made for.
// Run: php examples/pdo-transaction.php

namespace Plumber\Result\Examples\Transaction;

use Generator;
use LogicException;
use NoDiscard;
use PDO;
use PDOException;
use PDOStatement;
use Plumber\Result\Err;
use Plumber\Result\Result;

use function Plumber\Result\err;
use function Plumber\Result\gen;
use function Plumber\Result\ok;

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
#[NoDiscard]
function in_transaction(PDO $db, callable $work): Result
{
    $db->beginTransaction();
    $committed = false;
    try {
        $result = $work();
        if ($result->isOk()) {
            $db->commit();
            $committed = true;
        }

        return $result;
    } finally {
        // $work may have ended the transaction itself; a failing rollBack() would hide its exception.
        if (!$committed && $db->inTransaction()) {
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
#[NoDiscard]
function account_exists(PDO $db, string $id): Result
{
    $found = run($db, sql: 'SELECT 1 FROM accounts WHERE id = ?', params: [$id])->fetchColumn() !== false;

    return $found ? ok() : err(new AccountNotFound($id));
}

/**
 * @return Result<string, AccountNotFound|InsufficientFunds>
 */
#[NoDiscard]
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

// Work that ends the transaction itself and then fails: its exception still propagates instead of
// being replaced by rollBack()'s "There is no active transaction".
try {
    (void) in_transaction($db, static function () use ($db): Result {
        $db->commit();
        run($db, sql: 'UPDATE ledger SET total = 0', params: []);

        return account_exists($db, id: 'alice');
    });
} catch (PDOException $e) {
    echo "exception propagated: {$e->getMessage()}", PHP_EOL;
}
