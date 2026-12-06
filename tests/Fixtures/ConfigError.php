<?php

declare(strict_types=1);

namespace NandorDudas\Result\Tests\Fixtures;

enum ConfigError
{
    case InvalidJson;
    case BadPort;
}
