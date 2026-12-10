<?php

declare(strict_types=1);

// A small PDO database layer with Results where failures are expected: a missing setting, a
// missing row, a constraint violation, and a transaction where Ok commits and Err rolls back.
// SQL errors and connection failures stay exceptions: they're defects or infrastructure, and
// they belong to the boundary (an HTTP 500/503), not to every caller.
// A cache decorator memoizes reads and invalidates them through a generation token.
// Run: php examples/database.php

namespace Plumber\Result\Examples\Database;

use Closure;
use Generator;
use IteratorAggregate;
use LogicException;
use NoDiscard;
use PDO;
use PDOException;
use PDOStatement;
use Plumber\Result\Result;

use function Plumber\Result\err;
use function Plumber\Result\ok;

require_once __DIR__ . '/../vendor/autoload.php';

// #region errors
final readonly class MissingSetting
{
    public function __construct(
        public string $name,
    ) {}
}

final readonly class RowNotFound
{
    /**
     * @param array<array-key, scalar|null> $params
     */
    public function __construct(
        public string $sql,
        public array $params,
    ) {}
}

/**
 * An integrity constraint failed (SQLSTATE class 23: unique, foreign key, not null, check).
 * Portable across MySQL, PostgreSQL and SQLite, unlike driver error codes.
 */
final readonly class ConstraintViolation
{
    public function __construct(
        public string $sqlState,
        public string $message,
    ) {}

    /**
     * The violation, or null when the exception is something else (and must keep propagating).
     */
    public static function from(PDOException $e): ?self
    {
        $sqlState = (string) $e->getCode(); // PDOException's code is the SQLSTATE

        return str_starts_with($sqlState, '23') ? new self($sqlState, $e->getMessage()) : null;
    }
}

// #endregion errors

// #region config
final readonly class DatabaseConfig
{
    /**
     * @param array<int, mixed> $options PDO attributes, merged over the defaults
     */
    public function __construct(
        public string $dsn,
        public ?string $username = null,
        #[\SensitiveParameter]
        public ?string $password = null,
        public array $options = [],
    ) {}

    /**
     * MySQL settings from the environment. An empty password is allowed; a missing one isn't.
     *
     * @param array<string, string>|null $env defaults to getenv()
     *
     * @return Result<self, MissingSetting>
     */
    public static function mysqlFromEnvironment(?array $env = null): Result
    {
        $env ??= getenv();
        foreach (['DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'] as $name) {
            if (!array_key_exists($name, $env)) {
                return err(new MissingSetting($name));
            }
        }

        return ok(
            new self(
                dsn: sprintf(
                    'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                    $env['DB_HOST'] ?? 'localhost',
                    (int) ($env['DB_PORT'] ?? 3306),
                    $env['DB_DATABASE'],
                    $env['DB_CHARSET'] ?? 'utf8mb4',
                ),
                username: $env['DB_USERNAME'],
                password: $env['DB_PASSWORD'],
                options: [PDO::ATTR_TIMEOUT => 10],
            ),
        );
    }

    public static function sqliteInMemory(): self
    {
        return new self('sqlite::memory:');
    }
}

// #endregion config

// #region row
/**
 * One fetched row. The typed getters keep `mixed` out of the application: a column that is
 * missing or of another type is a schema mismatch, so it throws (a defect), it isn't an Err.
 */
final readonly class Row
{
    /**
     * @param array<string, mixed> $columns
     */
    public function __construct(
        public array $columns,
    ) {}

    public function string(string $column): string
    {
        return is_string($this->columns[$column] ?? null)
            ? $this->columns[$column]
            : throw $this->mismatch($column, 'string');
    }

    public function int(string $column): int
    {
        return is_int($this->columns[$column] ?? null)
            ? $this->columns[$column]
            : throw $this->mismatch($column, 'int');
    }

    private function mismatch(string $column, string $type): LogicException
    {
        return new LogicException("Column {$column} is not a {$type}.");
    }
}

// #endregion row

// #region contracts
/**
 * A forward-only result set.
 *
 * @extends IteratorAggregate<int, Row>
 */
interface RowsInterface extends IteratorAggregate
{
    /**
     * @return Row|null the next row, or null when there are no more
     */
    #[\NoDiscard]
    public function next(): ?Row;

    /**
     * @return list<Row> the remaining rows; closes the set
     */
    #[\NoDiscard]
    public function all(): array;

    public function close(): void;
}

interface ConnectionInterface
{
    public bool $isConnected { get; }

    /**
     * @throws PDOException when the server can't be reached: infrastructure, not an expected failure.
     */
    public function connect(): void;

    public function disconnect(): void;
}

interface DatabaseInterface extends ConnectionInterface
{
    /**
     * Runs a write. A constraint violation is an Err; any other SQL error throws.
     *
     * @param array<array-key, scalar|null> $params
     *
     * @return Result<int, ConstraintViolation> the number of affected rows
     */
    #[\NoDiscard('a constraint violation would go unnoticed')]
    public function execute(string $sql, array $params = []): Result;

    /**
     * @param array<array-key, scalar|null> $params
     */
    #[\NoDiscard]
    public function query(string $sql, array $params = []): RowsInterface;

    /**
     * @param array<array-key, scalar|null> $params
     *
     * @return Result<Row, RowNotFound>
     */
    #[\NoDiscard]
    public function fetchOne(string $sql, array $params = []): Result;

    /**
     * @param array<array-key, scalar|null> $params
     *
     * @return list<Row>
     */
    #[\NoDiscard]
    public function fetchAll(string $sql, array $params = []): array;

    /**
     * @throws LogicException when the driver has no insert ID.
     */
    #[\NoDiscard]
    public function lastInsertId(?string $sequence = null): string;

    /**
     * Runs `$work` in a transaction. Only an Ok commits; an Err rolls back. An exception
     * rolls back and propagates unchanged.
     *
     * @template T
     * @template E
     *
     * @param callable(DatabaseInterface): Result<T, E> $work
     *
     * @return Result<T, E>
     *
     * @throws LogicException when a transaction is already open.
     */
    #[\NoDiscard('an Err rolled the transaction back')]
    public function transaction(callable $work): Result;
}

// #endregion contracts

// #region database
final class Rows implements RowsInterface
{
    private bool $closed = false;

    public function __construct(
        private readonly PDOStatement $statement,
    ) {}

    #[\Override]
    #[\NoDiscard]
    public function next(): ?Row
    {
        $this->ensureOpen();
        /** @var array<string, mixed>|false $columns */
        $columns = $this->statement->fetch(PDO::FETCH_ASSOC);

        return $columns === false ? null : new Row($columns);
    }

    #[\Override]
    #[\NoDiscard]
    public function all(): array
    {
        $this->ensureOpen();
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->statement->fetchAll(PDO::FETCH_ASSOC);
        $this->close();

        return array_map(
            /** @param array<string, mixed> $columns */
            static fn(array $columns): Row => new Row($columns),
            $rows,
        );
    }

    /**
     * @return Generator<int, Row>
     */
    #[\Override]
    public function getIterator(): Generator
    {
        try {
            while (($row = $this->next()) !== null) {
                yield $row;
            }
        } finally {
            $this->close();
        }
    }

    #[\Override]
    public function close(): void
    {
        if (!$this->closed) {
            $this->statement->closeCursor();
            $this->closed = true;
        }
    }

    public function __destruct()
    {
        $this->close();
    }

    private function ensureOpen(): void
    {
        if ($this->closed) {
            throw new LogicException('The result set is closed.');
        }
    }
}

/**
 * Connects lazily, on the first query.
 */
final class Database implements DatabaseInterface
{
    private const array DEFAULT_OPTIONS = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
    ];

    private ?PDO $pdo = null;

    #[\Override]
    public bool $isConnected {
        get => $this->pdo !== null;
    }

    public function __construct(
        private readonly DatabaseConfig $config,
    ) {}

    #[\Override]
    public function connect(): void
    {
        $this->pdo ??= new PDO(
            $this->config->dsn,
            $this->config->username,
            $this->config->password,
            $this->config->options + self::DEFAULT_OPTIONS,
        );
    }

    #[\Override]
    public function disconnect(): void
    {
        if ($this->pdo?->inTransaction() === true) {
            $this->pdo->rollBack();
        }

        $this->pdo = null;
    }

    #[\Override]
    #[\NoDiscard('a constraint violation would go unnoticed')]
    public function execute(string $sql, array $params = []): Result
    {
        try {
            return ok($this->run($sql, $params)->rowCount());
        } catch (PDOException $e) {
            $violation = ConstraintViolation::from($e);

            return $violation === null ? throw $e : err($violation);
        }
    }

    #[\Override]
    #[\NoDiscard]
    public function query(string $sql, array $params = []): RowsInterface
    {
        return new Rows($this->run($sql, $params));
    }

    #[\Override]
    #[\NoDiscard]
    public function fetchOne(string $sql, array $params = []): Result
    {
        $rows = $this->query($sql, $params);
        $row = $rows->next();
        $rows->close();

        return $row === null ? err(new RowNotFound($sql, $params)) : ok($row);
    }

    #[\Override]
    #[\NoDiscard]
    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->all();
    }

    #[\Override]
    #[\NoDiscard]
    public function lastInsertId(?string $sequence = null): string
    {
        $id = $this->pdo()->lastInsertId($sequence);

        return $id === false ? throw new LogicException('The driver reported no insert ID.') : $id;
    }

    #[\Override]
    #[\NoDiscard('an Err rolled the transaction back')]
    public function transaction(callable $work): Result
    {
        $pdo = $this->pdo();
        if ($pdo->inTransaction()) {
            throw new LogicException('Transactions cannot be nested.');
        }

        $pdo->beginTransaction();
        $committed = false;
        try {
            $result = $work($this);
            if ($result->isOk()) {
                $pdo->commit();
                $committed = true;
            }

            return $result;
        } finally {
            // The work may have ended the transaction itself (MySQL commits implicitly on DDL).
            if (!$committed && $this->pdo?->inTransaction() === true) {
                $pdo->rollBack();
            }
        }
    }

    private function pdo(): PDO
    {
        $this->connect();

        return $this->pdo ?? throw new LogicException('Not connected.');
    }

    /**
     * @param array<array-key, scalar|null> $params
     */
    private function run(string $sql, array $params): PDOStatement
    {
        $statement = $this->pdo()->prepare($sql);
        if ($statement === false) {
            throw new LogicException("Can't prepare: {$sql}"); // only without ERRMODE_EXCEPTION
        }

        $statement->execute($params);

        return $statement;
    }
}

// #endregion database

// #region cache
/**
 * The part of PSR-16 (`Psr\SimpleCache\CacheInterface`) this layer needs. In an application,
 * implement it with a two-line adapter over your PSR-16 cache.
 */
interface CacheInterface
{
    public function get(string $key, mixed $default = null): mixed;

    public function set(string $key, mixed $value, ?int $ttl = null): bool;
}

enum CacheMiss
{
    case Miss;
}

/**
 * Memoizes fetchOne() and fetchAll(). Every execute() and every committed transaction replaces a
 * random generation token that is part of each key, so stale entries are never read again and simply
 * expire. Nothing else in the cache store is touched, and a write is detected by the method
 * called, not by guessing from the SQL text.
 */
final class CachedDatabase implements DatabaseInterface
{
    private const string GENERATION_KEY = 'db.generation';

    public private(set) int $hits = 0;

    #[\Override]
    public bool $isConnected {
        get => $this->database->isConnected;
    }

    public function __construct(
        private readonly DatabaseInterface $database,
        private readonly CacheInterface $cache,
        private readonly int $ttl = 3_600,
    ) {}

    #[\Override]
    public function connect(): void
    {
        $this->database->connect();
    }

    #[\Override]
    public function disconnect(): void
    {
        $this->database->disconnect();
    }

    #[\Override]
    #[\NoDiscard('a constraint violation would go unnoticed')]
    public function execute(string $sql, array $params = []): Result
    {
        try {
            return $this->database->execute($sql, $params);
        } finally {
            $this->invalidate(); // even on a violation: some drivers apply part of a multi-row write
        }
    }

    #[\Override]
    #[\NoDiscard]
    public function query(string $sql, array $params = []): RowsInterface
    {
        return $this->database->query($sql, $params);
    }

    #[\Override]
    #[\NoDiscard]
    public function fetchOne(string $sql, array $params = []): Result
    {
        $row = $this->remember($this->key('one', $sql, $params), fn(): ?Row => $this->database
            ->fetchOne($sql, $params)
            ->unwrapOr(null));

        return $row === null ? err(new RowNotFound($sql, $params)) : ok($row);
    }

    #[\Override]
    #[\NoDiscard]
    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->remember(
            $this->key('all', $sql, $params),
            /** @return list<Row> */
            fn(): array => $this->database->fetchAll($sql, $params),
        );
    }

    #[\Override]
    #[\NoDiscard]
    public function lastInsertId(?string $sequence = null): string
    {
        return $this->database->lastInsertId($sequence);
    }

    /**
     * The work gets the uncached database: reads inside the transaction see its own writes.
     */
    #[\Override]
    #[\NoDiscard('an Err rolled the transaction back')]
    public function transaction(callable $work): Result
    {
        return $this->database->transaction($work)->inspect($this->invalidate(...));
    }

    /**
     * @param array<array-key, scalar|null> $params
     */
    private function key(string $kind, string $sql, array $params): string
    {
        return sprintf('db.%s.%s.%s', $this->generation(), $kind, hash('xxh128', serialize([$sql, $params])));
    }

    /**
     * A cached null (a missing row) is a hit too: only the CacheMiss sentinel means "not cached".
     *
     * @template V
     *
     * @param Closure(): V $load
     *
     * @return V
     */
    private function remember(string $key, Closure $load): mixed
    {
        /** @var V|CacheMiss $cached the cache returns what this method stored under the key */
        $cached = $this->cache->get($key, CacheMiss::Miss);
        if (!$cached instanceof CacheMiss) {
            $this->hits++;

            return $cached;
        }

        $value = $load();
        $this->cache->set($key, $value, $this->ttl);

        return $value;
    }

    private function generation(): string
    {
        // @mago-expect analysis:mixed-assignment checked by is_string() below
        $generation = $this->cache->get(self::GENERATION_KEY);

        return is_string($generation) ? $generation : 'initial';
    }

    private function invalidate(): void
    {
        // A fresh random token, not a read-increment-write counter: two processes invalidating at
        // once can't end up on the same value. No TTL: it must outlive every entry keyed by it.
        $this->cache->set(self::GENERATION_KEY, bin2hex(random_bytes(8)));
    }
}

// #endregion cache

/**
 * An in-memory cache for the example.
 */
final class ArrayCache implements CacheInterface
{
    /** @var array<string, mixed> */
    private array $items = [];

    #[\Override]
    public function get(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->items) ? $this->items[$key] : $default;
    }

    #[\Override]
    public function set(string $key, mixed $value, ?int $ttl = null): bool
    {
        $this->items[$key] = $value;

        return true;
    }
}

// #region usage
/**
 * @return Result<string, ConstraintViolation>
 */
#[NoDiscard]
function register(DatabaseInterface $db, string $name, string $email): Result
{
    return $db->transaction(static function (DatabaseInterface $tx) use ($name, $email): Result {
        $inserted = $tx->execute('INSERT INTO users (name, email) VALUES (?, ?)', [$name, $email]);
        if ($inserted->isErr()) {
            return $inserted; // rolls back
        }

        $id = $tx->lastInsertId();
        $logged = $tx->execute('INSERT INTO audit (event) VALUES (?)', ["registered {$id}"]);

        return $logged->map(static fn(): string => $id);
    });
}

// #endregion usage

echo
    DatabaseConfig::mysqlFromEnvironment(['DB_DATABASE' => 'app'])->match(
        ok: static fn(DatabaseConfig $config): string => "mysql config: {$config->dsn}",
        err: static fn(MissingSetting $e): string => "mysql config: {$e->name} is not set",
    ),
    PHP_EOL;

$db = new CachedDatabase(new Database(DatabaseConfig::sqliteInMemory()), new ArrayCache());
echo 'connected before first query: ', $db->isConnected ? 'yes' : 'no', PHP_EOL;

(void) $db->execute('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL, email TEXT NOT NULL UNIQUE)');
(void) $db->execute('CREATE TABLE audit (id INTEGER PRIMARY KEY, event TEXT NOT NULL)');

foreach ([
    ['Ada',       'ada@example.com'],
    ['Grace',     'grace@example.com'],
    ['Ada again', 'ada@example.com'],
] as [$name, $email]) {
    echo
        register($db, $name, $email)->match(
            ok: static fn(string $id): string => "registered {$name} as #{$id}",
            err: static fn(
                ConstraintViolation $e,
            ): string => "rejected {$name}: constraint violation (SQLSTATE {$e->sqlState})",
        ),
        PHP_EOL;
}

$count = static fn(): string => implode(', ', array_map(
    static fn(Row $row): string => "{$row->string('table')} {$row->int('n')}",
    $db->fetchAll(
        "SELECT 'users' AS \"table\", COUNT(*) AS n FROM users UNION ALL SELECT 'audit', COUNT(*) FROM audit",
    ),
));
echo 'rows: ', $count(), PHP_EOL;
echo 'rows: ', $count(), " (cache hits: {$db->hits})", PHP_EOL;

foreach (['grace@example.com', 'nobody@example.com', 'nobody@example.com'] as $email) {
    echo
        $db->fetchOne('SELECT name FROM users WHERE email = ?', [$email])->match(
            ok: static fn(Row $user): string => "found {$user->string('name')}",
            err: static fn(): string => "no user {$email}",
        ),
        " (cache hits: {$db->hits})",
        PHP_EOL;
}

try {
    (void) $db->transaction(static function (DatabaseInterface $tx): Result {
        (void) $tx->execute('DELETE FROM audit');

        throw new LogicException('bug in the middle of a transaction');
    });
} catch (LogicException $e) {
    echo "exception propagated: {$e->getMessage()}", PHP_EOL;
}

echo 'rows: ', $count(), ' (the delete was rolled back)', PHP_EOL;
