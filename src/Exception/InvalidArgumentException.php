<?php

declare(strict_types=1);

namespace NandorDudas\Result\Exception;

/**
 * `from_array()` got an array that is not `['ok' => true, 'value' => …]` or
 * `['ok' => false, 'error' => …]`. Untrusted input, so an `\Exception`: `try_catch()` turns it
 * into an `Err`.
 */
final class InvalidArgumentException extends \InvalidArgumentException implements ResultException {}
