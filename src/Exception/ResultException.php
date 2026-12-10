<?php

declare(strict_types=1);

namespace Plumber\Result\Exception;

use Throwable;

/**
 * Marker for everything this library throws: `catch (ResultException $e)` catches all of it.
 */
interface ResultException extends Throwable {}
