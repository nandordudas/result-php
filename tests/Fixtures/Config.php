<?php

declare(strict_types=1);

namespace NandorDudas\Result\Tests\Fixtures;

final class Config
{
    /**
     * @var int
     *
     * @readonly
     */
    public $port;

    public function __construct(int $port)
    {
        $this->port = $port;
    }
}
