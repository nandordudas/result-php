<?php

declare(strict_types=1);

namespace NandorDudas\Result\Tests\Fixtures;

final readonly class Config
{
    public function __construct(
        public int $port,
    ) {}
}
