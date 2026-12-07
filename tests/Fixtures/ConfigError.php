<?php

declare(strict_types=1);

namespace NandorDudas\Result\Tests\Fixtures;

/**
 * An error family: one final class per case (`InvalidJson`, `BadPort`), the PHP 7.2 stand-in
 * for an enum. `catch(BadPort::class, …)` recovers one case, `catch(ConfigError::class, …)` all.
 */
interface ConfigError {}
