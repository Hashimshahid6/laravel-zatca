<?php

declare(strict_types=1);

namespace Hashim\Zatca\Tests\Laravel;

use Hashim\Zatca\Laravel\Zatca;
use Hashim\Zatca\Laravel\ZatcaServiceProvider;
use Hashim\Zatca\Phase1Qr;
use Orchestra\Testbench\TestCase;

final class ZatcaFacadeTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [ZatcaServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('zatca.seller_name', 'شركة الاختبار');
        $app['config']->set('zatca.vat_number', '300000000000003');
    }

    public function test_facade_builds_qr_from_config(): void
    {
        $base64 = Zatca::qr('2024-01-15T10:30:00Z', 115, 15);
        $decoded = Phase1Qr::decode($base64);

        $this->assertSame('شركة الاختبار', $decoded->sellerName);
        $this->assertSame('300000000000003', $decoded->vatNumber);
        $this->assertSame('115.00', $decoded->total);
        $this->assertSame('15.00', $decoded->vat);
    }

    public function test_config_is_merged_with_defaults(): void
    {
        $this->assertArrayHasKey('seller_name', config('zatca'));
    }
}
