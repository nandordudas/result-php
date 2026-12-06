<?php

declare(strict_types=1);

namespace NandorDudas\Result\Benchmarks;

use JsonException;

/**
 * The order handler in the usual throwing style, without any Result.
 */
final class ThrowingOrderHandler
{
    /**
     * @throws JsonException
     * @throws InvalidOrder
     */
    public static function handle(string $body): float
    {
        // @mago-expect analysis:mixed-assignment json_decode() returns mixed; the checks below narrow it
        $data = json_decode($body, associative: true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($data) || !is_string($data['sku'] ?? null)) {
            throw new InvalidOrder('sku');
        }

        if (!is_int($data['quantity'] ?? null) || $data['quantity'] < 1) {
            throw new InvalidOrder('quantity');
        }

        if (!is_float($data['unitPrice'] ?? null) || $data['unitPrice'] < 0) {
            throw new InvalidOrder('unitPrice');
        }

        $order = new Order($data['sku'], $data['quantity'], $data['unitPrice']);

        return $order->quantity * $order->unitPrice;
    }
}
