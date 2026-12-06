<?php

declare(strict_types=1);

namespace NandorDudas\Result\Benchmarks;

final readonly class Order
{
    public function __construct(
        public string $sku,
        public int $quantity,
        public float $unitPrice,
    ) {}
}
