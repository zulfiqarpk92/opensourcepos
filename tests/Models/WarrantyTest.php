<?php

declare(strict_types=1);

namespace Tests\Models;

use App\Models\Warranty;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Database;
use Config\OSPOS;
use Tests\Support\DatabaseBootstrapTrait;
use Tests\Support\ItemFixtureTrait;

final class WarrantyTest extends CIUnitTestCase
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

        config(OSPOS::class)->update_settings();
    }

    public function testSearch_AppliesFilters(): void
    {
        $serial = 'FLT' . uniqid();
        [$supplierId, $customerId] = [$this->createSupplier('Vendor'), $this->createPerson('Ali', 'Khan')];
        $sentId = $this->createClaim("{$serial}-A", ['supplier_id' => $supplierId, 'customer_id' => $customerId, 'sent_date' => '2026-03-05 23:30:00']);
        $rejectedId = $this->createClaim("{$serial}-B", ['status' => 'rejected', 'sent_date' => '2026-03-06 00:10:00']);
        $this->createClaim("{$serial}-C", ['deleted' => 1]);

        $this->assertSame([$rejectedId, $sentId], $this->foundIds($serial));
        $this->assertSame([$sentId], $this->foundIds($serial, ['statuses' => ['sent', 'partial']]));
        $this->assertSame([$sentId], $this->foundIds($serial, ['supplier_id' => $supplierId]));
        $this->assertSame([$sentId], $this->foundIds($serial, ['start_date' => '2026-03-01', 'end_date' => '2026-03-05']));
        $this->assertSame([$sentId], $this->foundIds('Ali Khan', ['supplier_id' => $supplierId]));
        $this->assertSame(2, model(Warranty::class)->getFoundRows($serial, []));
    }

    public function testSearch_SortsAndPages(): void
    {
        $serial = 'SRT' . uniqid();
        $ids = [$this->createClaim("{$serial}-A"), $this->createClaim("{$serial}-B")];
        $model = model(Warranty::class);

        $this->assertSame($ids, array_map('intval', array_column($model->search($serial, [], 0, 0, 'serial_number', 'asc')->getResultArray(), 'warranty_id')));
        $this->assertSame(array_reverse($ids), array_map('intval', array_column($model->search($serial, [], 0, 0, 'serial_number; DROP', 'x')->getResultArray(), 'warranty_id')));
        $this->assertSame([$ids[0]], array_map('intval', array_column($model->search($serial, [], 1, 1)->getResultArray(), 'warranty_id')));
    }

    public function testGetOpenBySerial_IgnoresClosedDeletedAndExcludedClaims(): void
    {
        $serial = 'OPN' . uniqid();
        $this->createClaim($serial, ['status' => 'partial']);
        $this->createClaim($serial, ['deleted' => 1]);
        $model = model(Warranty::class);
        $this->assertNull($model->getOpenBySerial($serial));

        $openId = $this->createClaim($serial);

        $this->assertSame($openId, (int) $model->getOpenBySerial($serial)->warranty_id);
        $this->assertNull($model->getOpenBySerial($serial, $openId));
    }

    public function testLookupSaleBySerial_ReturnsLatestCompletedSale(): void
    {
        $serial = 'SAL' . uniqid();
        $supplierId = $this->createSupplier('Maker');
        $customerId = $this->createPerson('Sara', 'Noor');
        $model = model(Warranty::class);
        $this->createSale($serial, $supplierId, $customerId, ['sale_status' => CANCELED]);
        $this->createSale($serial, $supplierId, $customerId, ['sale_status' => SUSPENDED]);
        $this->createSale($serial, $supplierId, $customerId, ['sale_type' => SALE_TYPE_RETURN], -1);
        $this->assertNull($model->lookupSaleBySerial($serial));
        $this->assertNull($model->lookupSaleBySerial(''));

        $saleId = $this->createSale($serial, $supplierId, $customerId, ['sale_time' => '2026-02-01 00:00:00']);
        $this->createSale($serial, $supplierId, $customerId, ['sale_time' => '2026-01-01 00:00:00']);

        $sale = $model->lookupSaleBySerial($serial);
        $this->assertSame([$saleId, $customerId, $supplierId], [(int) $sale->sale_id, (int) $sale->customer_id, (int) $sale->supplier_id]);
        $this->assertSame(['Sara', 'Maker'], [$sale->customer_first_name, $sale->supplier_name]);
    }

    public function testSaveValue_InsertsThenUpdates(): void
    {
        $warrantyId = $this->createClaim('SAV' . uniqid());
        $changes = ['status' => 'fulfilled'];

        $this->assertTrue(model(Warranty::class)->saveValue($changes, $warrantyId));

        $claim = model(Warranty::class)->getInfo($warrantyId);
        $this->assertSame(['fulfilled', 'Broken'], [$claim->status, $claim->issue_description]);
    }

    public function testDeleteList_HidesClaims(): void
    {
        $warrantyId = $this->createClaim('DEL' . uniqid());
        $model = model(Warranty::class);

        $this->assertFalse($model->deleteList([]));
        $this->assertTrue($model->deleteList([$warrantyId]));

        $this->assertNull($model->getInfo($warrantyId));
        $this->seeInDatabase('warranties', ['warranty_id' => $warrantyId, 'deleted' => 1]);
    }

    /**
     * @return list<int>
     */
    private function foundIds(string $search, array $filters = []): array
    {
        return array_map('intval', array_column(model(Warranty::class)->search($search, $filters)->getResultArray(), 'warranty_id'));
    }

    private function createClaim(string $serialNumber, array $fields = []): int
    {
        $data = $fields + ['serial_number' => $serialNumber, 'sent_date' => '2026-03-01 00:00:00', 'issue_description' => 'Broken', 'employee_id' => 1];
        $this->assertTrue(model(Warranty::class)->saveValue($data));

        return $data['warranty_id'];
    }

    private function createPerson(string $firstName, string $lastName): int
    {
        Database::connect()->table('people')->insert(['first_name' => $firstName, 'last_name' => $lastName]);

        return (int) Database::connect()->insertID();
    }

    private function createSupplier(string $companyName): int
    {
        $personId = $this->createPerson('Supplier', 'Person');
        Database::connect()->table('suppliers')->insert(['person_id' => $personId, 'company_name' => $companyName]);

        return $personId;
    }

    private function createSale(string $serialNumber, int $supplierId, int $customerId, array $fields, int $quantity = 1): int
    {
        $db = Database::connect();
        $itemId = $this->createTestItem();
        $db->table('items')->where('item_id', $itemId)->update(['supplier_id' => $supplierId]);
        $db->table('customers')->ignore(true)->insert(['person_id' => $customerId, 'employee_id' => 1]);
        $db->table('sales')->insert($fields + ['customer_id' => $customerId, 'employee_id' => 1, 'comment' => '', 'sale_status' => COMPLETED, 'sale_type' => SALE_TYPE_POS]);
        $saleId = (int) $db->insertID();
        $db->table('sales_items')->insert(['sale_id' => $saleId, 'item_id' => $itemId, 'line' => 1, 'serialnumber' => $serialNumber, 'quantity_purchased' => $quantity, 'item_cost_price' => 1, 'item_unit_price' => 1, 'item_location' => 1]);

        return $saleId;
    }
}
