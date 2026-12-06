<?php

declare(strict_types=1);

namespace NandorDudas\Result\Benchmarks;

use Exception;
use Generator;
use JsonException;
use NandorDudas\Result\Err;
use NandorDudas\Result\Ok;
use NandorDudas\Result\Result;

use function NandorDudas\Result\err;
use function NandorDudas\Result\gen;
use function NandorDudas\Result\ok;
use function NandorDudas\Result\try_catch;

/**
 * The order handler in four Result styles: decode a JSON order, validate three fields, return
 * the total. ThrowingOrderHandler runs the same checks and builds the same Order.
 */
final class OrderHandler
{
    /**
     * @return Result<float, OrderError>
     */
    public static function andThen(string $body): Result
    {
        return self::decode($body)
            ->andThen(self::validate(...))
            ->map(static fn(Order $order): float => $order->quantity * $order->unitPrice);
    }

    /**
     * @return Result<float, OrderError>
     */
    public static function manual(string $body): Result
    {
        $data = self::decode($body);
        if ($data->isErr()) {
            return $data;
        }

        $order = self::validate($data->unwrap());
        if ($order->isErr()) {
            return $order;
        }

        $order = $order->unwrap();

        return ok($order->quantity * $order->unitPrice);
    }

    /**
     * The manual style with a decoder that never throws: the JSON error is read from
     * json_last_error() instead of being caught.
     *
     * @return Result<float, OrderError>
     */
    public static function noThrow(string $body): Result
    {
        // @mago-expect analysis:mixed-assignment json_decode() returns mixed; validate() narrows it
        $data = json_decode($body, associative: true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return err(OrderError::InvalidJson);
        }

        $order = self::validate($data);
        if ($order->isErr()) {
            return $order;
        }

        $order = $order->unwrap();

        return ok($order->quantity * $order->unitPrice);
    }

    /**
     * @return Result<float, OrderError>
     */
    public static function gen(string $body): Result
    {
        return gen(
            /** @return Generator<int, Err<OrderError>, mixed, Ok<float>> */
            static function () use ($body): Generator {
                // @mago-expect analysis:mixed-assignment the decoded body is mixed until validate() narrows it
                $data = yield from self::decode($body)->bind();
                $order = yield from self::validate($data)->bind();

                return ok($order->quantity * $order->unitPrice);
            },
        );
    }

    /**
     * @return Result<mixed, OrderError>
     */
    private static function decode(string $body): Result
    {
        return try_catch(
            static fn(): mixed => json_decode($body, associative: true, flags: JSON_THROW_ON_ERROR),
            static fn(Exception $e): OrderError => $e instanceof JsonException ? OrderError::InvalidJson : throw $e,
        );
    }

    /**
     * @return Result<Order, OrderError>
     */
    private static function validate(mixed $data): Result
    {
        if (!is_array($data) || !is_string($data['sku'] ?? null)) {
            return err(OrderError::InvalidSku);
        }

        if (!is_int($data['quantity'] ?? null) || $data['quantity'] < 1) {
            return err(OrderError::InvalidQuantity);
        }

        if (!is_float($data['unitPrice'] ?? null) || $data['unitPrice'] < 0) {
            return err(OrderError::InvalidUnitPrice);
        }

        return ok(new Order($data['sku'], $data['quantity'], $data['unitPrice']));
    }
}
