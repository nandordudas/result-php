<?php

declare(strict_types=1);

namespace Plumber\Result\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs every example in its own PHP process (they declare functions and classes), so the code
 * in the README and the docs is checked against the library.
 */
#[CoversNothing]
final class ExamplesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function examples(): iterable
    {
        yield 'parse-config' => ['parse-config.php', <<<'TXT'
            listening on 8080
            invalid config: InvalidJson
            listening on 3000
            invalid config: PortOutOfRange

            TXT];
        yield 'transfer' => ['transfer.php', <<<'TXT'
            begin alice → bob
            end
            sent 30
            begin alice → carol
            end
            no account carol
            begin bob → alice
            end
            balance 50 < 500

            TXT];
        yield 'signup' => ['signup.php', <<<'TXT'
            201 {"id":1}
            409 {"error":"email already registered"}
            422 {"errors":[{"field":"email","reason":"must be an email address"},{"field":"password","reason":"must be at least 12 characters"},{"field":"age","reason":"must be an integer ≥ 18"}]}
            409 {"error":"email already registered"}
            503 {"error":"try again later"}

            TXT];
        yield 'http-client' => ['http-client.php', <<<'TXT'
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

            TXT];
        yield 'files' => ['files.php', <<<'TXT'
            write a.txt: 5 bytes
            copy a → b: 5 bytes
            copy a → b: already exists: b.txt
            read b.txt: "hello"
            read c.txt: not found: c.txt
            write into missing dir: I/O failed: d.txt
            files left: a.txt, b.txt

            TXT];
        yield 'pdo-transaction' => ['pdo-transaction.php', <<<'TXT'
            sent 30 → alice 70, bob 50
            no account carol → alice 70, bob 50
            bob can't send 500 → alice 70, bob 50
            exception propagated: SQLSTATE[HY000]: General error: 1 no such table: ledger

            TXT];
        yield 'queue' => ['queue.php', <<<'TXT'
            thumbnail 400×300
            failed: unsupported_format
            failed: too_large
            failed: malformed_job
            malformed reply: not a thumbnail

            TXT];
        yield 'database' => ['database.php', <<<'TXT'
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

            TXT];
        yield 'state-machine' => ['state-machine.php', <<<'TXT'
            Release notes: PUBLISH refused in draft: Event "PUBLISH" cannot be handled in state "draft".
            Release notes: SUBMIT refused in draft: An empty document cannot be submitted.
            Blog post: PUBLISH refused in review: Only editors can publish.
            Blog post is now review
            Blog post: published

            TXT];
    }

    #[DataProvider('examples')]
    public function testExamplePrints(string $file, string $expected): void
    {
        $output = [];
        $status = -1;
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../examples/' . $file), $output, $status);

        static::assertSame(0, $status);
        static::assertSame($expected, implode("\n", $output) . "\n");
    }
}
