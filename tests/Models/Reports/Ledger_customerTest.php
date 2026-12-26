<?php

declare(strict_types=1);

namespace Tests\Models\Reports;

use App\Models\Customer;
use App\Models\Reports\Ledger_customer;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Database;
use Config\OSPOS;
use Tests\Support\DatabaseBootstrapTrait;
use Tests\Support\ItemFixtureTrait;

final class Ledger_customerTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use DatabaseBootstrapTrait;
    use ItemFixtureTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $seedOnce    = true;
    protected $refresh     = false;
    protected $namespace   = 'App';

    private int $customerId;

    protected function setUp(): void
    {
        $this->resetDatabaseOnce();

        parent::setUp();

        config(OSPOS::class)->update_settings();
        service('language')->setLocale('en');
        bcscale(2);

        $db = Database::connect();
        $db->table('people')->insert(['first_name' => 'Ledger', 'last_name' => 'Customer']);
        $this->customerId = (int) $db->insertID();
        $db->table('customers')->insert(['person_id' => $this->customerId, 'init_balance' => '100.00', 'employee_id' => 1]);
    }

    protected function tearDown(): void
    {
        config(OSPOS::class)->update_settings();

        parent::tearDown();
    }

    public function testGetData_MatchesClosingBalance(): void
    {
        $this->addSale('2031-01-31 23:59:59', [[1, 40]], [['Cash', '30', '2031-01-31 23:59:59']]);
        $this->addSale('2031-02-02 10:00:00', [[2, 100, 50, FIXED], [1, 200, 10, PERCENT]], [
            ['Cash', '100', '2031-01-20 09:00:00'],
            ['Cash', '150', '2031-02-02 10:00:00', ['cash_refund' => 20]],
            [lang('Sales.due'), '90', '2031-02-02 10:00:00'],
            [PAYMENT_TYPE_ORDER_DISCOUNT, '10', '2031-02-02 10:00:00'],
            ['Cash', '0.05', '2031-02-02 10:00:00', ['cash_adjustment' => CASH_ADJUSTMENT_TRUE]],
        ]);
        $returnId = $this->addSale('2031-02-05 10:00:00', [[-1, 60]], [['Cash', '-60', '2031-02-05 10:00:00']], ['sale_type' => SALE_TYPE_RETURN]);
        $this->addSale('2031-02-06 10:00:00', [[1, 999]], [['Cash', '5', '2031-02-06 10:00:00']], ['sale_status' => SUSPENDED, 'sale_type' => SALE_TYPE_QUOTE]);
        $this->addSale('2031-02-06 10:00:00', [[1, 888]], [], ['sale_status' => CANCELED]);
        $this->addSale('2031-03-01 00:00:00', [[1, 777]], [['Cash', '7', '2031-02-28 23:59:59']]);

        $ledger   = $this->ledger();
        $customer = model(Customer::class);

        $this->assertSame('10.00', $ledger['opening']);
        $this->assertSame('193.05', $ledger['closing']);
        $this->assertSame($ledger['opening'], $customer->get_closing_balance($this->customerId, '2031-01-31 23:59:59'));
        $this->assertSame($ledger['closing'], $customer->get_closing_balance($this->customerId, '2031-02-28 23:59:59'));
        $this->assertSame($ledger['closing'], array_reduce($ledger['aging'], static fn (string $sum, string $amount): string => bcadd($sum, $amount, 2), '0.00'));
        $this->assertSame(['330.05', '130.00', '10.00', '60.00', '60.00', '7.00'], array_map(static fn (array $entry): string => bcadd($entry['debit'], $entry['credit'], 2), $ledger['entries']));
        $this->assertSame([150.0, 180.0], array_map('floatval', array_column($ledger['entries'][0]['items'], 'total')));
        $this->assertSame(["POS {$returnId}", '60.00'], [$ledger['entries'][3]['voucher'], $ledger['entries'][3]['credit']]);
        $this->assertSame("POS {$returnId}", $ledger['entries'][4]['against']);
        $this->assertSame('60.00', $ledger['entries'][4]['debit']);
    }

    public function testGetData_AddsExcludedTaxOnly(): void
    {
        config(OSPOS::class)->settings['tax_included'] = '0';
        $saleId = $this->addSale('2031-02-02 10:00:00', [[1, 100]], []);
        $itemId = Database::connect()->table('sales_items')->where('sale_id', $saleId)->get()->getRow()->item_id;

        foreach (['A' => ['1', '5'], 'B' => ['1', '3'], 'C' => ['0', '9']] as $name => [$type, $amount]) {
            Database::connect()->table('sales_items_taxes')->insert(['sale_id' => $saleId, 'item_id' => $itemId, 'line' => 1, 'name' => $name, 'percent' => 1, 'tax_type' => $type, 'item_tax_amount' => $amount]);
        }

        $this->assertSame('208.00', $this->ledger()['closing']);
        $this->assertSame('208.00', model(Customer::class)->get_closing_balance($this->customerId));
    }

    private function ledger(): array
    {
        return model(Ledger_customer::class)->getData(['customer_id' => $this->customerId, 'start_date' => '2031-02-01', 'end_date' => '2031-02-28']);
    }

    private function addSale(string $time, array $lines, array $payments, array $sale = []): int
    {
        $db = Database::connect();
        $db->table('sales')->insert($sale + ['sale_time' => $time, 'customer_id' => $this->customerId, 'employee_id' => 1, 'comment' => '', 'sale_status' => COMPLETED, 'sale_type' => SALE_TYPE_POS]);
        $saleId = (int) $db->insertID();

        foreach ($lines as $index => $line) {
            $db->table('sales_items')->insert(['sale_id' => $saleId, 'item_id' => $this->createTestItem(), 'line' => $index + 1, 'quantity_purchased' => $line[0], 'item_unit_price' => $line[1], 'discount' => $line[2] ?? 0, 'discount_type' => $line[3] ?? PERCENT, 'item_cost_price' => 0, 'item_location' => 1]);
        }

        foreach ($payments as $payment) {
            $db->table('sales_payments')->insert(($payment[3] ?? []) + ['sale_id' => $saleId, 'payment_type' => $payment[0], 'payment_amount' => $payment[1], 'payment_time' => $payment[2], 'cash_refund' => 0, 'cash_adjustment' => CASH_ADJUSTMENT_FALSE, 'employee_id' => 1, 'reference_code' => '']);
        }

        return $saleId;
    }
}
