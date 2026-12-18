<?php

declare(strict_types=1);

namespace Hashim\Zatca\Tests;

use DateTimeImmutable;
use DateTimeZone;
use Hashim\Zatca\Phase1Qr;
use Hashim\Zatca\Support\VatNumber;
use Hashim\Zatca\Tlv;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class Phase1QrTest extends TestCase
{
    public function test_matches_known_sample(): void
    {
        $qr = Phase1Qr::make('Bobs Records', '310122393500003', '2022-04-25T15:30:00Z', 1000, 150);

        $this->assertSame(
            'AQxCb2JzIFJlY29yZHMCDzMxMDEyMjM5MzUwMDAwMwMUMjAyMi0wNC0yNVQxNTozMDowMFoEBzEwMDAuMDAFBjE1MC4wMA==',
            $qr->toBase64()
        );
    }

    public function test_round_trip_with_arabic_seller(): void
    {
        $qr = Phase1Qr::make('شركة الاختبار', '300000000000003', '2024-01-15T10:30:00Z', '115.00', '15.00');
        $decoded = Phase1Qr::decode($qr->toBase64());

        $this->assertSame('شركة الاختبار', $decoded->sellerName);
        $this->assertSame('115.00', $decoded->total);
    }

    public function test_timestamp_is_converted_to_utc(): void
    {
        $qr = Phase1Qr::make('Shop', '300000000000003', new DateTimeImmutable('2024-01-15 13:30:00', new DateTimeZone('Asia/Riyadh')), 1, 0);

        $this->assertSame('2024-01-15T10:30:00Z', $qr->timestamp);
    }

    public function test_amounts_are_formatted_to_two_decimals(): void
    {
        $qr = Phase1Qr::make('Shop', '300000000000003', '2024-01-15T10:30:00Z', 1234.5, '0.1');

        $this->assertSame('1234.50', $qr->total);
        $this->assertSame('0.10', $qr->vat);
    }

    public function test_invalid_vat_number_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Phase1Qr::make('Shop', '123', 'now', 1, 1);
    }

    public function test_negative_amount_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Phase1Qr::make('Shop', '300000000000003', 'now', -1, 0);
    }

    public function test_decode_rejects_garbage_and_missing_tags(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Phase1Qr::decode(base64_encode(Tlv::encode([1 => 'only seller'])));
    }

    public function test_tlv_rejects_values_over_255_bytes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Tlv::encode([1 => str_repeat('a', 256)]);
    }

    public function test_vat_number_format(): void
    {
        $this->assertTrue(VatNumber::isValid('310122393500003'));
        $this->assertFalse(VatNumber::isValid('410122393500003'));
        $this->assertFalse(VatNumber::isValid('31012239350000'));
        $this->assertFalse(VatNumber::isValid('31012239350000a'));
    }
}
