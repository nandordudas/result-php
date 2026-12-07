<?php

declare(strict_types=1);

namespace NandorDudas\Result\Tests\Fixtures;

use UnexpectedValueException;

/**
 * `json_decode()` that throws, as `JSON_THROW_ON_ERROR` does from PHP 7.3 on.
 */
final class Json
{
    /**
     * @return mixed
     *
     * @throws UnexpectedValueException
     */
    public static function decode(string $json, bool $associative = false)
    {
        $value = json_decode($json, $associative);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new UnexpectedValueException(json_last_error_msg());
        }

        return $value;
    }
}
