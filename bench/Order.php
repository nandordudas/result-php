<?php

declare(strict_types=1);

namespace Plumber\Result\Benchmarks;

final readonly class Order
{
    public function __construct(
        public string $sku,
        public int $quantity,
        public float $unitPrice,
    ) {}
}
