<?php

declare(strict_types=1);

namespace NandorDudas\Result\Tests;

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
