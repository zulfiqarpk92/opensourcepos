<?php

declare(strict_types=1);

namespace Tests\Models;

use App\Models\Supplier;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Database;
use Config\OSPOS;
use Tests\Support\DatabaseBootstrapTrait;
use Tests\Support\ItemFixtureTrait;

final class SupplierTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use DatabaseBootstrapTrait;
    use ItemFixtureTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $seedOnce    = true;
    protected $refresh     = false;
    protected $namespace   = 'App';

    protected function setUp(): void
    {
        $this->resetDatabaseOnce();

        parent::setUp();
    }

    public function testGetOutstandingBalance_AddsReceivingsAndSubtractsPayments(): void
    {
        $db = Database::connect();
        $db->table('people')->insert(['first_name' => 'Balance', 'last_name' => 'Supplier']);
        $supplierId = (int) $db->insertID();
        $db->table('suppliers')->insert(['person_id' => $supplierId, 'company_name' => 'Balance Supplier', 'init_balance' => '100.50']);
        $db->table('receivings')->insert(['receiving_time' => '2031-03-05 12:00:00', 'supplier_id' => $supplierId, 'employee_id' => 1, 'comment' => '']);
        $receivingId = (int) $db->insertID();
        $itemId = $this->createTestItem();

        foreach ([1, 2] as $line) {
            $db->table('receivings_items')->insert(['receiving_id' => $receivingId, 'item_id' => $itemId, 'line' => $line, 'quantity_purchased' => 1, 'receiving_quantity' => 1, 'item_cost_price' => 0, 'item_unit_price' => 200, 'discount' => 20, 'discount_type' => FIXED, 'item_location' => 1]);
        }

        foreach (['2031-03-06 09:00:00' => '150', '2031-03-07 09:00:00' => '60', '2031-03-08 09:00:00' => '-10'] as $time => $amount) {
            $db->table('suppliers_payments')->insert(['supplier_id' => $supplierId, 'receiving_id' => $receivingId, 'amount_tendered' => $amount, 'payment_date' => $time]);
        }

        $supplier = model(Supplier::class);

        $this->assertSame('260.50', $supplier->getOutstandingBalance($supplierId));
        $this->assertSame('310.50', $supplier->getOutstandingBalance($supplierId, '2031-03-06 23:59:59'));
        $this->assertSame('100.50', $supplier->getOutstandingBalance($supplierId, '2031-03-04 23:59:59'));
        $this->assertSame('0.00', $supplier->getOutstandingBalance(0));
    }

    public function testGetOutstandingBalance_IsUnchangedByFullReturnOfDiscountedReceiving(): void
    {
        $db = Database::connect();
        $db->table('people')->insert(['first_name' => 'Return', 'last_name' => 'Supplier']);
        $supplierId = (int) $db->insertID();
        $db->table('suppliers')->insert(['person_id' => $supplierId, 'company_name' => 'Return Supplier', 'init_balance' => '0']);
        $itemId = $this->createTestItem();
        $supplier = model(Supplier::class);

        foreach ([10 => '930.00', -10 => '0.00'] as $quantity => $balance) {
            $db->table('receivings')->insert(['receiving_time' => '2031-04-05 12:00:00', 'supplier_id' => $supplierId, 'employee_id' => 1, 'comment' => '']);
            $receivingId = (int) $db->insertID();

            foreach ([[90, 50, FIXED], [10, 20, PERCENT]] as $line => [$price, $discount, $type]) {
                $db->table('receivings_items')->insert(['receiving_id' => $receivingId, 'item_id' => $itemId, 'line' => $line + 1, 'quantity_purchased' => $quantity, 'receiving_quantity' => 1, 'item_cost_price' => 0, 'item_unit_price' => $price, 'discount' => $discount, 'discount_type' => $type, 'item_location' => 1]);
            }

            $this->assertSame($balance, $supplier->getOutstandingBalance($supplierId));
        }
    }

    public function testGetCategories_OffersOnlyNamedDepartments(): void
    {
        $settings = config(OSPOS::class)->settings;

        foreach ([['Lab', '', [LAB_SUPPLIER => 'Lab']], ['', 'X-Ray', [XRAY_SUPPLIER => 'X-Ray']], ['', '', []]] as [$lab, $xray, $departments]) {
            config(OSPOS::class)->settings = ['lab_category' => $lab, 'xray_category' => $xray] + $settings;
            $categories = model(Supplier::class)->get_categories();
            unset($categories[GOODS_SUPPLIER], $categories[COST_SUPPLIER]);
            $this->assertSame($departments, $categories);
        }

        config(OSPOS::class)->settings = $settings;
    }
}
