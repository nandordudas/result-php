<?php

declare(strict_types=1);

// Generator do-notation: `yield from $result->bind()` unwraps an Ok or stops at the first Err,
// and the generator's finally blocks run before gen() returns.
// Run: php examples/transfer.php

namespace Plumber\Result\Examples;

use Generator;
use NoDiscard;
use Plumber\Result\Err;
use Plumber\Result\Ok;
use Plumber\Result\Result;

use function Plumber\Result\err;
use function Plumber\Result\gen;
use function Plumber\Result\ok;

require_once __DIR__ . '/../vendor/autoload.php';

final readonly class AccountNotFound
{
    public function __construct(
        public string $id,
    ) {}
}

final readonly class InsufficientFunds
{
    public function __construct(
        public int $balance,
        public int $amount,
    ) {}
}

final class Bank
{
    /** @var array<string, int> */
    public array $balances = ['alice' => 100, 'bob' => 20];

    /**
     * @return Result<int, AccountNotFound>
     */
    public function balance(string $id): Result
    {
        return array_key_exists($id, $this->balances) ? ok($this->balances[$id]) : err(new AccountNotFound($id));
    }
}

/**
 * @return Result<int, InsufficientFunds>
 */
#[NoDiscard]
function debit(int $balance, int $amount): Result
{
    return $amount <= $balance ? ok($balance - $amount) : err(new InsufficientFunds($balance, $amount));
}

// #region transfer
/**
 * @return Result<string, AccountNotFound|InsufficientFunds>
 */
#[NoDiscard]
function transfer(Bank $bank, string $from, string $to, int $amount): Result
{
    return gen(
        /** @return Generator<int, Err<AccountNotFound|InsufficientFunds>, mixed, Ok<string>> */
        static function () use ($bank, $from, $to, $amount): Generator {
            echo "begin {$from} → {$to}", PHP_EOL;
            try {
                $source = yield from $bank->balance($from)->bind();
                $target = yield from $bank->balance($to)->bind();
                $remaining = yield from debit($source, $amount)->bind();

                $bank->balances[$from] = $remaining;
                $bank->balances[$to] = $target + $amount;

                return ok("sent {$amount}");
            } finally {
                echo 'end', PHP_EOL;
            }
        },
    );
}

// #endregion transfer

// #region handle
$bank = new Bank();
foreach ([
    ['alice', 'bob',   30],
    ['alice', 'carol', 10],
    ['bob',   'alice', 500],
] as [$from, $to, $amount]) {
    echo
        transfer($bank, $from, $to, $amount)->match(
            ok: static fn(string $receipt): string => $receipt,
            err: static fn(AccountNotFound|InsufficientFunds $e): string => match (true) {
                $e instanceof AccountNotFound => "no account {$e->id}",
                $e instanceof InsufficientFunds => "balance {$e->balance} < {$e->amount}",
            },
        ),
        PHP_EOL;
}

// #endregion handle
