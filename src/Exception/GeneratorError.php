<?php

declare(strict_types=1);

namespace NandorDudas\Result\Exception;

use Error;

/**
 * A `gen()` body broke the protocol: it yielded something other than `yield from $result->bind()`,
 * or a generator was resumed after it yielded an `Err`. A defect, so an `\Error`.
 */
final class GeneratorError extends Error implements ResultException {}
