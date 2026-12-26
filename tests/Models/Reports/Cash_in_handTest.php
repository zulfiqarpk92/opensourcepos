<?php

declare(strict_types=1);

namespace Tests\Models\Reports;

use App\Models\Reports\Cash_in_hand;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Database;
use Tests\Support\DatabaseBootstrapTrait;
use Tests\Support\ExpenseFixtureTrait;
use Tests\Support\ItemFixtureTrait;

final class Cash_in_handTest extends CIUnitTestCase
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

    private array $before;

    protected function setUp(): void
    {
        $this->resetDatabaseOnce();

        parent::setUp();

        $this->before = model(Cash_in_hand::class)->getData([]);
    }

    public function testGetData_ReturnsNetWorthOfAllParts(): void
    {
        $itemId = $this->createTestItem();
        Database::connect()->table('items')->where('item_id', $itemId)->update(['cost_price' => 30]);
        Database::connect()->table('item_quantities')->insert(['item_id' => $itemId, 'location_id' => 1, 'quantity' => 4]);

        $this->addSale([['Cash', 500, 0], [lang('Sales.due'), 200, 0]], [$itemId, $this->createTestItem()]);
        $this->addReceiving($itemId, ['quantity_purchased' => 2, 'receiving_quantity' => 10, 'item_unit_price' => 15, 'discount' => 20, 'discount_type' => FIXED]);
        $this->addSupplierPayment('100');
        $this->addExpense('50');
        $this->addExpense('25', ['is_monthly' => 1]);
        $this->addExpense('999', ['deleted' => 1]);
        $this->addExpense('-1000');

        $this->assertChanges([
            'investment'       => '1000.00',
            'payment'          => '500.00',
            'receivable'       => '200.00',
            'supplier_payment' => '100.00',
            'payable'          => '180.00',
            'expense'          => '75.00',
            'inventory'        => '120.00',
            'cash_in_hand'     => '1325.00',
            'net_worth'        => '465.00',
        ]);
    }

    public function testGetData_CountsMoneyBackFromSupplier(): void
    {
        $this->addSupplierPayment('-100');

        $this->assertChanges(['supplier_payment' => '-100.00', 'payable' => '100.00', 'cash_in_hand' => '100.00']);
    }

    public function testGetData_CountsOnlyMoneyAsCash(): void
    {
        $this->addSale([
            ['Cash', 300, 40],
            ['Debit Card', 60, 0],
            [PAYMENT_TYPE_ORDER_DISCOUNT, 7, 0],
            [lang('Sales.giftcard') . ':12', 8, 0],
            [lang('Sales.rewards'), 9, 0],
            ['Cash Adjustment', 1, 0, CASH_ADJUSTMENT_TRUE],
        ]);
        $this->addSale([['Cash', 5000, 0]], [], SUSPENDED);

        $this->assertChanges(['payment' => '320.00', 'cash_in_hand' => '320.00', 'net_worth' => '320.00']);
    }

    public function testGetData_AddsOpeningBalances(): void
    {
        $db = Database::connect();
        $db->table('customers')->insert(['person_id' => $this->createPerson(), 'init_balance' => '70', 'employee_id' => 1]);
        $db->table('suppliers')->insert(['person_id' => $this->createPerson(), 'company_name' => 'Opening', 'init_balance' => '30']);

        $this->assertChanges(['receivable' => '70.00', 'payable' => '30.00', 'net_worth' => '40.00']);
    }

    private function assertChanges(array $expected): void
    {
        $changes = [];

        foreach (model(Cash_in_hand::class)->getData([]) as $key => $value) {
            $changes[$key] = bcsub($value, $this->before[$key], 2);
        }

        $this->assertEquals($expected, array_filter($changes, static fn (string $change): bool => $change !== '0.00'));
    }

    private function createPerson(): int
    {
        Database::connect()->table('people')->insert(['first_name' => 'Balance', 'last_name' => 'Sheet']);

        return (int) Database::connect()->insertID();
    }

    private function addSale(array $payments, array $itemIds = [], int $status = COMPLETED): void
    {
        $db = Database::connect();
        $db->table('sales')->insert(['sale_time' => '2031-01-01 10:00:00', 'employee_id' => 1, 'comment' => '', 'sale_status' => $status, 'sale_type' => SALE_TYPE_POS]);
        $saleId = (int) $db->insertID();

        foreach ($itemIds as $line => $itemId) {
            $db->table('sales_items')->insert(['sale_id' => $saleId, 'item_id' => $itemId, 'line' => $line + 1, 'quantity_purchased' => 1, 'item_cost_price' => 0, 'item_unit_price' => 350, 'item_location' => 1]);
        }

        foreach ($payments as $payment) {
            $db->table('sales_payments')->insert(['sale_id' => $saleId, 'payment_type' => $payment[0], 'payment_amount' => $payment[1], 'cash_refund' => $payment[2], 'cash_adjustment' => $payment[3] ?? CASH_ADJUSTMENT_FALSE, 'employee_id' => 1, 'reference_code' => '']);
        }
    }

    private function addReceiving(int $itemId, array $line): void
    {
        $db = Database::connect();
        $db->table('receivings')->insert(['receiving_time' => '2031-01-01 10:00:00', 'employee_id' => 1, 'comment' => '']);
        $db->table('receivings_items')->insert($line + ['receiving_id' => $db->insertID(), 'item_id' => $itemId, 'line' => 1, 'item_cost_price' => 0, 'item_location' => 1]);
    }

    private function addSupplierPayment(string $amount): void
    {
        $supplierId = $this->createPerson();
        Database::connect()->table('suppliers')->insert(['person_id' => $supplierId, 'company_name' => 'Paid ' . $supplierId]);
        Database::connect()->table('suppliers_payments')->insert(['supplier_id' => $supplierId, 'amount_tendered' => $amount, 'payment_date' => '2031-01-01 10:00:00']);
    }

    private function addExpense(string $amount, array $expense = []): void
    {
        $this->createExpense(1, $this->createExpenseCategory(), $expense + ['amount' => $amount]);
    }
}
