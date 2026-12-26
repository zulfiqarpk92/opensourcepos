<?php

declare(strict_types=1);

namespace Tests\Models\Reports;

use App\Models\Reports\Summary_daily;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Database;
use Config\OSPOS;
use Tests\Support\DatabaseBootstrapTrait;
use Tests\Support\ExpenseFixtureTrait;
use Tests\Support\ItemFixtureTrait;

final class Summary_dailyTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use DatabaseBootstrapTrait;
    use ExpenseFixtureTrait;
    use ItemFixtureTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $seedOnce    = true;
    protected $refresh     = false;
    protected $namespace   = 'App';

    private static int $year = 2030;

    protected function setUp(): void
    {
        $this->resetDatabaseOnce();

        parent::setUp();

        config(OSPOS::class)->update_settings();
        config(OSPOS::class)->settings = ['tax_included' => '1', 'date_or_time_format' => '', 'lab_category' => 'Lab', 'xray_category' => 'X-Ray', 'currency_decimals' => '2'] + config(OSPOS::class)->settings;
        self::$year++;
    }

    protected function tearDown(): void
    {
        config(OSPOS::class)->update_settings();

        parent::tearDown();
    }

    public function testGetData_SeparatesDepartments(): void
    {
        foreach (['Goods' => ['100', '10', '30', GOODS_SUPPLIER], 'Lab' => ['200', '20', '40', LAB_SUPPLIER], 'X-Ray' => ['300', '25', '50', XRAY_SUPPLIER]] as $category => [$price, $expense, $payment, $supplierCategory]) {
            $this->addSale('02-03 10:00:00', $price, ['category' => $category]);
            $this->addExpense('02-03 11:00:00', $expense, $category);
            $this->addPayment('02-04 23:59:00', $payment, $supplierCategory);
        }

        $this->addPayment('02-04 08:00:00', '5', COST_SUPPLIER);

        $this->assertSame([['02-03', '100.00', '10.00', '0', '90.00'], ['02-04', '0', '0', '35.00', '-35.00']], $this->days('store'));
        $this->assertSame([['02-03', '200.00', '20.00', '0', '180.00'], ['02-04', '0', '0', '40.00', '-40.00']], $this->days('lab'));
        $this->assertSame([['02-03', '300.00', '25.00', '0', '275.00'], ['02-04', '0', '0', '50.00', '-50.00']], $this->days('xray'));
    }

    public function testGetData_KeepsEverythingInStoreWithoutDepartments(): void
    {
        config(OSPOS::class)->settings['lab_category'] = '';
        config(OSPOS::class)->settings['xray_category'] = ' ';
        $this->addSale('02-03 10:00:00', '100', ['category' => '']);
        $this->addPayment('02-03 10:00:00', '40', LAB_SUPPLIER);

        $this->assertSame([['02-03', '100.00', '0', '40.00', '60.00']], $this->days('store'));
        $this->assertSame([], $this->days('lab'));
    }

    public function testGetSummaryData_SubtractsMonthlyExpensesOnce(): void
    {
        $this->addSale('02-03 10:00:00', '100');
        $this->addExpense('02-03 11:00:00', '10', 'Rent');
        $this->addExpense('02-03 12:00:00', '7', 'Rent', ['deleted' => 1]);
        $this->addExpense('02-05 12:00:00', '30', 'Rent', ['is_monthly' => 1]);
        $this->addPayment('02-04 10:00:00', '-20', GOODS_SUPPLIER);

        $this->assertSame([['02-03', '100.00', '10.00', '0', '90.00'], ['02-04', '0', '0', '-20.00', '20.00'], ['02-05', '0', '0.00', '0', '0.00']], $this->days('store'));
        $this->assertSame(
            ['revenue' => '100.00', 'expenses' => '10.00', 'spayments' => '-20.00', 'monthly' => '30.00', 'profit' => '80.00'],
            model(Summary_daily::class)->getSummaryData($this->inputs('store'))
        );
    }

    public function testGetData_AppliesDiscountsAndSaleType(): void
    {
        $this->addSale('02-03 10:00:00', '100', [], ['quantity_purchased' => 2, 'discount' => 50, 'discount_type' => FIXED]);
        $this->addSale('02-03 10:00:00', '100', [], ['quantity_purchased' => 2, 'discount' => 10, 'discount_type' => PERCENT]);
        $this->addSale('02-03 10:00:00', '100', [], ['quantity_purchased' => -1], ['sale_type' => SALE_TYPE_RETURN]);
        $this->addSale('02-03 10:00:00', '999', [], [], ['sale_status' => SUSPENDED, 'sale_type' => SALE_TYPE_QUOTE]);
        $this->addSale('02-03 10:00:00', '888', [], [], ['sale_status' => CANCELED]);
        Database::connect()->table('stock_locations')->insert(['location_name' => 'Second']);
        $this->addSale('02-03 10:00:00', '777', [], ['item_location' => Database::connect()->insertID()]);

        $this->assertSame('230.00', $this->days('store', ['location_id' => '1'])[0][1]);
        $this->assertSame('1007.00', $this->days('store')[0][1]);
        $this->assertSame('330.00', $this->days('store', ['sale_type' => 'sales', 'location_id' => '1'])[0][1]);
        $this->assertSame('-100.00', $this->days('store', ['sale_type' => 'returns'])[0][1]);
        $this->assertSame('999.00', $this->days('store', ['sale_type' => 'quotes'])[0][1]);
    }

    public function testGetData_AddsExcludedTaxesWithoutMultiplyingSales(): void
    {
        config(OSPOS::class)->settings['tax_included'] = '0';
        [$saleId, $itemId] = $this->addSale('02-03 10:00:00', '100');

        foreach (['State' => ['1', '5'], 'City' => ['1', '3'], 'Internal' => ['0', '9']] as $name => [$type, $amount]) {
            Database::connect()->table('sales_items_taxes')->insert(['sale_id' => $saleId, 'item_id' => $itemId, 'line' => 1, 'name' => $name, 'percent' => 1, 'tax_type' => $type, 'item_tax_amount' => $amount]);
        }

        $this->assertSame('108.00', $this->days('store')[0][1]);
    }

    /**
     * @return list<array{string, string, string, string, string}>
     */
    private function days(string $reportFor, array $inputs = []): array
    {
        return array_map(
            static fn (array $day): array => [substr($day['date'], 5), $day['sales'], $day['expenses'], $day['spayments'], $day['profit']],
            model(Summary_daily::class)->getData($inputs + $this->inputs($reportFor))
        );
    }

    private function inputs(string $reportFor): array
    {
        return ['report_for' => $reportFor, 'start_date' => self::$year . '-02-01', 'end_date' => self::$year . '-02-28', 'sale_type' => 'complete', 'location_id' => 'all'];
    }

    /**
     * @return array{int, int}
     */
    private function addSale(string $time, string $price, array $itemData = [], array $line = [], array $sale = []): array
    {
        $db = Database::connect();
        $itemId = $this->createTestItem();
        $db->table('items')->where('item_id', $itemId)->update($itemData + ['category' => 'Goods']);
        $db->table('sales')->insert($sale + ['sale_time' => self::$year . "-{$time}", 'employee_id' => 1, 'comment' => '', 'sale_status' => COMPLETED, 'sale_type' => SALE_TYPE_POS]);
        $saleId = (int) $db->insertID();
        $db->table('sales_items')->insert($line + ['sale_id' => $saleId, 'item_id' => $itemId, 'line' => 1, 'quantity_purchased' => 1, 'item_cost_price' => 0, 'item_unit_price' => $price, 'item_location' => 1]);

        return [$saleId, $itemId];
    }

    private function addExpense(string $time, string $amount, string $category, array $expense = []): void
    {
        $row = Database::connect()->table('expense_categories')->where('category_name', $category)->get()->getRow();
        $this->createExpense(1, $row === null ? $this->createExpenseCategory(['category_name' => $category]) : (int) $row->expense_category_id, $expense + ['date' => self::$year . "-{$time}", 'amount' => $amount]);
    }

    private function addPayment(string $time, string $amount, int $supplierCategory): void
    {
        $db = Database::connect();
        $db->table('people')->insert(['first_name' => 'Daily', 'last_name' => 'Supplier']);
        $supplierId = (int) $db->insertID();
        $db->table('suppliers')->insert(['person_id' => $supplierId, 'company_name' => 'Daily ' . uniqid(), 'category' => $supplierCategory]);
        $db->table('suppliers_payments')->insert(['supplier_id' => $supplierId, 'amount_tendered' => $amount, 'payment_date' => self::$year . "-{$time}"]);
    }
}
