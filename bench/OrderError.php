<?php

declare(strict_types=1);

namespace NandorDudas\Result\Benchmarks;

enum OrderError
{
    case InvalidJson;
    case InvalidSku;
    case InvalidQuantity;
    case InvalidUnitPrice;
}
