<?php

declare(strict_types=1);

namespace Tests\Libraries;

use App\Libraries\Sale_lib;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\OSPOS;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DatabaseBootstrapTrait;

class Sale_libTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use DatabaseBootstrapTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $seedOnce    = true;
    protected $refresh     = false;
    protected $namespace   = 'App';

    private int $priorBcscale;
    private Sale_lib $saleLib;

    protected function setUp(): void
    {
        $this->resetDatabaseOnce();

        parent::setUp();

        config(OSPOS::class)->update_settings();
        $this->priorBcscale = bcscale(4);
        $this->saleLib      = new Sale_lib();
    }

    protected function tearDown(): void
    {
        bcscale($this->priorBcscale);

        parent::tearDown();
    }

    #[DataProvider('provideGetItemTotal_AppliesDiscount')]
    public function testGetItemTotal_AppliesDiscount(string $quantity, string $discount, int $discountType, float $expected): void
    {
        $total = $this->saleLib->get_item_total($quantity, '100.00', $discount, $discountType, true);

        $this->assertEqualsWithDelta($expected, (float) $total, 0.001);
    }

    /**
     * @return array<string, array{string, string, int, float}>
     */
    public static function provideGetItemTotal_AppliesDiscount(): array
    {
        return [
            'fixed, one unit'                         => ['1', '50.00', FIXED, 50.0],
            'fixed, once for all units'               => ['5', '50.00', FIXED, 450.0],
            'fixed, part of a unit'                   => ['0.500', '10.00', FIXED, 40.0],
            'fixed, return'                           => ['-5', '50.00', FIXED, -450.0],
            'fixed, return stored with negative sign' => ['-5', '-50.00', FIXED, -450.0],
            'fixed, no units'                         => ['0', '50.00', FIXED, 0.0],
            'percent, all units'                      => ['5', '10.00', PERCENT, 450.0],
            'percent, return'                         => ['-5', '10.00', PERCENT, -450.0],
        ];
    }
}
