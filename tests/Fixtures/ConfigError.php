<?php

declare(strict_types=1);

namespace Plumber\Result\Tests\Fixtures;

enum ConfigError
{
    case InvalidJson;
    case BadPort;
}
