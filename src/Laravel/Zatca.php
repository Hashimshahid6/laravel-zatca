<?php

declare(strict_types=1);

namespace Hashim\Zatca\Laravel;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Hashim\Zatca\Phase1Qr phase1(\DateTimeInterface|string $timestamp, int|float|string $total, int|float|string $vat)
 * @method static string qr(\DateTimeInterface|string $timestamp, int|float|string $total, int|float|string $vat)
 */
class Zatca extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'zatca';
    }
}
