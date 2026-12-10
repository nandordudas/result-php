<?php

declare(strict_types=1);

namespace Plumber\Result\Tests;

use NoDiscard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Plumber\Result\Err;
use Plumber\Result\Ok;
use Plumber\Result\Result;
use ReflectionClass;
use ReflectionFunction;
use ReflectionMethod;

use function Plumber\Result\ok;

/**
 * A discarded Result is almost always a bug (an ignored failure). PHP 8.5's #[\NoDiscard]
 * makes the engine warn about it; `(void)` marks a deliberate discard.
 */
#[CoversClass(Ok::class)]
#[CoversClass(Err::class)]
final class NoDiscardTest extends TestCase
{
    /** Methods called for an effect: a callback, or a throw when used as an assertion. */
    private const array EFFECTFUL = [
        'inspect',
        'inspectErr',
        'match',
        'unwrap',
        'expect',
        'unwrapErr',
        'unwrapOrElse',
        'bind',
    ];

    private const array PURE_FUNCTIONS = [
        'ok',
        'err',
        'try_catch',
        'gen',
        'all',
        'partition',
        'is_result_array',
        'from_array',
    ];

    public function testEveryPureMethodIsNoDiscard(): void
    {
        foreach ([Result::class, Ok::class, Err::class] as $class) {
            foreach (new ReflectionClass($class)->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->isConstructor() || in_array($method->getName(), self::EFFECTFUL, strict: true)) {
                    continue;
                }

                static::assertNotSame(
                    [],
                    $method->getAttributes(NoDiscard::class),
                    "{$class}::{$method->getName()}() lacks #[\\NoDiscard]",
                );
            }
        }
    }

    public function testEveryPureFunctionIsNoDiscard(): void
    {
        foreach (self::PURE_FUNCTIONS as $function) {
            static::assertNotSame(
                [],
                new ReflectionFunction("Plumber\\Result\\{$function}")->getAttributes(NoDiscard::class),
                "{$function}() lacks #[\\NoDiscard]",
            );
        }
    }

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
