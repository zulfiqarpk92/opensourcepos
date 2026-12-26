<?php

declare(strict_types=1);

namespace Tests\Models;

use App\Models\Receiving;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Tests\Support\EmployeeFixtureTrait;
use Tests\Support\ItemFixtureTrait;

/**
 * Regression tests: Receiving::delete_value() must
 * correctly reverse the stock quantity change it applied via
 * Item_quantity::changeQuantity(), using the same atomic upsert as the
 * sale-checkout and sale-cancel paths.
 */
class ReceivingTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use EmployeeFixtureTrait;
    use ItemFixtureTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $refresh     = true;
    protected $namespace   = 'App';

    private const LOCATION_ID = 1;

    protected function setUp(): void
    {
        parent::setUp();
    }

    protected function createSupplier(): int
    {
        $db = \Config\Database::connect();

        $db->table('people')->insert([
            'first_name'   => 'Test',
            'last_name'    => 'Supplier',
            'phone_number' => '555-0400',
            'email'        => 'supplier-' . uniqid() . '@test.com',
            'address_1'    => '',
            'address_2'    => '',
            'city'         => '',
            'state'        => '',
            'zip'          => '',
            'country'      => '',
            'comments'     => '',
        ]);
        $personId = (int) $db->insertID();

        $db->table('suppliers')->insert([
            'person_id' => $personId,
            'deleted'   => 0,
        ]);

        return $personId;
    }

    protected function buildReceivingLine(int $itemId, float $quantity, float $costPrice): array
    {
        return [
            0 => [
                'item_id'            => $itemId,
                'line'               => 0,
                'description'        => 'Test Item',
                'serialnumber'       => '',
                'quantity'           => $quantity,
                'receiving_quantity' => 1,
                'discount'           => 0,
                'discount_type'      => 0,
                'price'              => $costPrice,
                'item_location'      => self::LOCATION_ID,
            ],
        ];
    }

    public function testDeleteValueRestoresStockAfterReceiving(): void
    {
        $employeeId = $this->createEmployee();
        $supplierId = $this->createSupplier();
        $itemId     = $this->createTestItem(HAS_STOCK);

        // Deliberately no pre-existing item_quantities row for this item/location.

        $receivingModel = model(Receiving::class);
        $items          = $this->buildReceivingLine($itemId, 5, 1.00);

        $receivingId = $receivingModel->save_value(
            $items,
            $supplierId,
            $employeeId,
            'test receiving',
            'REF-' . uniqid(),
            'Cash'
        );

        $this->assertGreaterThan(0, $receivingId);
        $this->assertEqualsWithDelta(5.0, $this->getItemQuantity($itemId, self::LOCATION_ID), 0.001);

        $deleteResult = $receivingModel->delete_value($receivingId, $employeeId, true);

        $this->assertTrue($deleteResult);
        $this->assertEqualsWithDelta(0.0, $this->getItemQuantity($itemId, self::LOCATION_ID), 0.001);
    }

    public function testGetPurchasesBySupplier_ReturnsReceivingTotals(): void
    {
        $employeeId = $this->createEmployee();
        $supplierId = $this->createSupplier();
        $itemId     = $this->createTestItem(HAS_STOCK);
        $receivingModel = model(Receiving::class);

        $receivingId = $receivingModel->save_value(
            $this->buildReceivingLine($itemId, 2, 12.50),
            $supplierId,
            $employeeId,
            'history',
            'HIST-' . uniqid(),
            'Cash',
        );

        $this->assertGreaterThan(0, $receivingId);

        $purchases = $receivingModel->getPurchasesBySupplier($supplierId);
        $this->assertCount(1, $purchases);
        $this->assertSame($receivingId, (int) $purchases[0]['receiving_id']);
        $this->assertSame('25.00', number_format((float) $purchases[0]['total_amount'], 2, '.', ''));
        $this->assertSame('2.00', number_format((float) $purchases[0]['quantity'], 2, '.', ''));
    }

    public function testGetTotalPurchasesBySupplier_SumsLineTotals(): void
    {
        $employeeId = $this->createEmployee();
        $supplierId = $this->createSupplier();
        $itemId     = $this->createTestItem(HAS_STOCK);
        $receivingModel = model(Receiving::class);

        $receivingModel->save_value(
            $this->buildReceivingLine($itemId, 2, 10.00),
            $supplierId,
            $employeeId,
            'first',
            'TOT-A-' . uniqid(),
            'Cash',
        );
        $receivingModel->save_value(
            $this->buildReceivingLine($itemId, 3, 5.00),
            $supplierId,
            $employeeId,
            'second',
            'TOT-B-' . uniqid(),
            'Cash',
        );

        $this->assertSame('35.00', $receivingModel->getTotalPurchasesBySupplier($supplierId));
        $this->assertSame('0.00', $receivingModel->getTotalPurchasesBySupplier(0));
    }

    public function testGetTotalPurchasesBySupplier_SubtractsLineDiscountsUpToADate(): void
    {
        $supplierId = $this->createSupplier();
        $itemId     = $this->createTestItem(HAS_STOCK);
        $first      = $this->insertReceiving($supplierId, '2031-01-31 23:59:59', [
            ['item_id' => $itemId, 'quantity_purchased' => 2, 'receiving_quantity' => 10, 'item_unit_price' => 5, 'discount' => 7, 'discount_type' => FIXED],
            ['item_id' => $itemId, 'quantity_purchased' => 1, 'receiving_quantity' => 1, 'item_unit_price' => 50, 'discount' => 10, 'discount_type' => PERCENT],
        ]);
        $this->insertReceiving($supplierId, '2031-02-01 00:00:00', [['item_id' => $itemId, 'quantity_purchased' => 1, 'receiving_quantity' => 1, 'item_unit_price' => 4]]);
        $model = model(Receiving::class);

        $this->assertSame('142.00', $model->getTotalPurchasesBySupplier($supplierId));
        $this->assertSame('138.00', $model->getTotalPurchasesBySupplier($supplierId, '2031-01-31 23:59:59'));

        $purchases = $model->getPurchasesBySupplier($supplierId);
        $this->assertSame([$first, 138.0, 21.0], [(int) $purchases[0]['receiving_id'], (float) $purchases[0]['total_amount'], (float) $purchases[0]['quantity']]);
    }

    private function insertReceiving(int $supplierId, string $time, array $lines): int
    {
        $db = \Config\Database::connect();
        $db->table('receivings')->insert(['receiving_time' => $time, 'supplier_id' => $supplierId, 'employee_id' => $this->createEmployee(), 'comment' => '']);
        $receivingId = (int) $db->insertID();

        foreach ($lines as $number => $line) {
            $db->table('receivings_items')->insert($line + ['receiving_id' => $receivingId, 'line' => $number + 1, 'item_cost_price' => 0, 'discount' => 0, 'discount_type' => PERCENT, 'item_location' => self::LOCATION_ID]);
        }

        return $receivingId;
    }
}
