<?php

declare(strict_types=1);

namespace NandorDudas\Result\Exception;

use Throwable;

/**
 * Marker for everything this library throws: `catch (ResultException $e)` catches all of it.
 */
interface ResultException extends Throwable {}
