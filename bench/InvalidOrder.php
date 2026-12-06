<?php

declare(strict_types=1);

namespace NandorDudas\Result\Benchmarks;

use Exception;

final class InvalidOrder extends Exception
{
    public function __construct(
        public readonly string $field,
    ) {
        parent::__construct("invalid {$field}");
    }
}
