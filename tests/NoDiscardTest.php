<?php

declare(strict_types=1);

namespace NandorDudas\Result\Tests;

use NandorDudas\Result\Ok;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use function NandorDudas\Result\ok;

/**
 * A discarded Result is almost always a bug (an ignored failure). PHP 8.5's #[\NoDiscard]
 * makes the engine warn about it; `(void)` marks a deliberate discard.
 */
#[CoversClass(Ok::class)]
final class NoDiscardTest extends TestCase
{
    /** #[\NoDiscard] raises E_USER_WARNING, not E_WARNING. */
    public function testDiscardingAResultWarns(): void
    {
        $warnings = [];
        set_error_handler(static function (int $errno, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        }, E_USER_WARNING);

        try {
            // Both analyzers reject a discarded result outright (PHPStan's error cannot even be
            // ignored), so the method name is hidden from them to reach PHP's runtime warning.
            $map = self::methodName();
            // @mago-expect analysis:string-member-selector
            ok(1)->{$map}(static fn(int $x): int => $x + 1);
            (void) ok(1)->map(static fn(int $x): int => $x + 1);
        } finally {
            restore_error_handler();
        }

        static::assertCount(1, $warnings);
        static::assertStringContainsString('map()', implode("\n", $warnings));
    }

    private static function methodName(): string
    {
        return 'map';
    }
}
