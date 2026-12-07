<?php

declare(strict_types=1);

namespace NandorDudas\Result\Exception;

use Error;
use Throwable;

/**
 * Thrown by `unwrap()`, `expect()`, `unwrapErr()`, `assert_ok()` and `assert_err()`.
 *
 * Reaching the wrong variant there is a defect, so this is an `\Error`, which `try_catch()` never
 * catches. The unexpected error or value is in `$cause` (and in `getPrevious()` when it is a
 * `Throwable`).
 */
final class UnwrapError extends Error implements ResultException
{
    /**
     * @var mixed
     *
     * @readonly
     */
    public $cause;

    /**
     * @param mixed $cause
     */
    public function __construct(string $message, $cause = null)
    {
        parent::__construct($message, 0, $cause instanceof Throwable ? $cause : null);
        $this->cause = $cause;
    }
}
