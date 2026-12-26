<?php

declare(strict_types=1);

namespace Tests\Libraries;

use App\Libraries\Sale_lib;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Database;
use Config\OSPOS;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DatabaseBootstrapTrait;
use Tests\Support\ItemFixtureTrait;

class Sale_libTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use DatabaseBootstrapTrait;
    use ItemFixtureTrait;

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

    public function testAddItem_KeepsKitItemOffWholesaleLine(): void
    {
        $itemId = (string) $this->createTestItem();
        Database::connect()->table('items')->where('item_id', $itemId)->update(['unit_price' => '10.00', 'wsale_price' => '8.00']);
        $discount = '0';
        $this->saleLib->empty_cart();

        $this->saleLib->add_item($itemId, 1, '1', $discount, PERCENT, PRICE_MODE_STANDARD, null, null, '8.00');
        $this->saleLib->add_item($itemId, 1, '1', $discount, PERCENT, PRICE_MODE_KIT, PRICE_OPTION_ALL, PRINT_ALL);

        $this->assertSame([8.0, 10.0], array_map('floatval', array_column($this->saleLib->get_cart(), 'price')));
    }

    #[DataProvider('provideGetItemTotal_AppliesDiscount')]
    public function testGetItemTotal_AppliesDiscount(string $quantity, string $discount, int $discountType, float $expected): void
    {
        $total = $this->saleLib->get_item_total($quantity, '100.00', $discount, $discountType, true);

        $this->assertEqualsWithDelta($expected, (float) $total, 0.001);
    }

    #[DataProvider('provideGetOrderDiscountAmount_AppliesAfterLineDiscounts')]
    public function testGetOrderDiscountAmount_AppliesAfterLineDiscounts(string $quantity, float $value, int $discountType, ?string $expected): void
    {
        $this->sellWithLineDiscount($quantity);

        $this->assertSame($expected, $this->saleLib->getOrderDiscountAmount($value, $discountType));
        $this->assertEqualsWithDelta((float) $quantity * 90, (float) $this->saleLib->get_total(), 0.001);
    }

    /**
     * @return array<string, array{string, float, int, string|null}>
     */
    public static function provideGetOrderDiscountAmount_AppliesAfterLineDiscounts(): array
    {
        return [
            'percent of the discounted total' => ['10', 10.0, PERCENT, '90.00'],
            'fixed'                           => ['10', 12.345, FIXED, '12.35'],
            'whole sale'                      => ['10', 900.0, FIXED, '900.00'],
            'above total'                     => ['10', 900.01, FIXED, null],
            'zero'                            => ['10', 0.0, FIXED, null],
            'percent of a return'             => ['-10', 10.0, PERCENT, '-90.00'],
            'fixed on a return'               => ['-10', 40.0, FIXED, '-40.00'],
            'above return total'              => ['-10', 900.01, FIXED, null],
        ];
    }

    public function testGetOrderDiscountAmount_CountsDueAsUnpaid(): void
    {
        $this->sellWithLineDiscount('10');
        $this->saleLib->addPayment(lang('Sales.cash'), '600.00');
        $this->saleLib->addPayment(lang('Sales.due'), '300.00');

        $this->assertSame('300.00', $this->saleLib->getOrderDiscountAmount(300.0, FIXED));
        $this->assertNull($this->saleLib->getOrderDiscountAmount(300.01, FIXED));
    }

    private function sellWithLineDiscount(string $quantity): void
    {
        $this->saleLib->clear_all();
        $this->saleLib->set_cart([1 => ['item_id' => -5, 'line' => 1, 'quantity' => $quantity, 'price' => '100.00', 'discount' => '10.00', 'discount_type' => PERCENT, 'stock_type' => HAS_STOCK, 'item_location' => 1]]);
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
