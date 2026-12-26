<?php

declare(strict_types=1);

namespace Tests\Models\Reports;

use App\Models\Reports\Detailed_receivings;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Database;
use Config\OSPOS;
use Tests\Support\DatabaseBootstrapTrait;
use Tests\Support\ItemFixtureTrait;

final class Detailed_receivingsTest extends CIUnitTestCase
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
        Database::connect()->query('DROP TEMPORARY TABLE IF EXISTS ' . Database::connect()->prefixTable('receivings_items_temp'));
    }

    public function testGetData_MultipliesByPackSizePerLine(): void
    {
        $itemId = $this->createTestItem();
        $first  = $this->addReceiving([
            ['item_id' => $itemId, 'quantity_purchased' => 2, 'receiving_quantity' => 100, 'item_unit_price' => 5, 'item_cost_price' => 4],
            ['item_id' => $itemId, 'quantity_purchased' => 1, 'receiving_quantity' => 12, 'item_unit_price' => 10, 'item_cost_price' => 10, 'discount' => 10, 'discount_type' => PERCENT],
            ['item_id' => $this->createTestItem(), 'quantity_purchased' => 3, 'receiving_quantity' => 1, 'item_unit_price' => 7, 'item_cost_price' => 7, 'discount' => 1, 'discount_type' => FIXED],
        ]);
        $second = $this->addReceiving([['item_id' => $itemId, 'quantity_purchased' => 1, 'receiving_quantity' => 1, 'item_unit_price' => 9, 'item_cost_price' => 9]]);
        $inputs = ['start_date' => '2031-04-01', 'end_date' => '2031-04-30', 'receiving_type' => 'all', 'location_id' => 'all', 'definition_ids' => []];
        $report = model(Detailed_receivings::class);

        $report->create($inputs);
        $data = $report->getData($inputs);

        $this->assertSame([$first, $second], array_map('intval', array_column($data['summary'], 'receiving_id')));
        $this->assertSame([1128.0, 9.0], array_map('floatval', array_column($data['summary'], 'total')));
        $this->assertSame(187.0, (float) $data['summary'][0]['profit']);
        $this->assertSame([1000.0, 108.0, 20.0], array_map('floatval', array_column($data['details'][0], 'total')));
        $this->assertSame([100.0, 12.0, 1.0], array_map('floatval', array_column($data['details'][0], 'receiving_quantity')));
        $this->assertSame(1137.0, (float) $report->getSummaryData($inputs)['total']);
    }

    public function testGetData_ReturnMirrorsFixedDiscount(): void
    {
        $line   = ['item_id' => $this->createTestItem(), 'receiving_quantity' => 1, 'item_unit_price' => 100, 'item_cost_price' => 100, 'discount' => 10, 'discount_type' => FIXED];
        $bought = $this->addReceiving([['quantity_purchased' => 1] + $line]);
        $return = $this->addReceiving([['quantity_purchased' => -1] + $line]);
        $report = model(Detailed_receivings::class);

        $report->create(['start_date' => '2031-04-01', 'end_date' => '2031-04-30']);

        $this->assertSame(90.0, (float) $report->getDataByReceivingId((string) $bought)['total']);
        $this->assertSame(-90.0, (float) $report->getDataByReceivingId((string) $return)['total']);
        $this->assertSame(10.0, (float) $report->getDataByReceivingId((string) $return)['profit']);
    }

    private function addReceiving(array $lines): int
    {
        $db = Database::connect();
        $db->table('receivings')->insert(['receiving_time' => '2031-04-05 10:00:00', 'employee_id' => 1, 'comment' => '']);
        $receivingId = (int) $db->insertID();

        foreach ($lines as $index => $line) {
            $db->table('receivings_items')->insert($line + ['receiving_id' => $receivingId, 'line' => $index + 1, 'discount' => 0, 'discount_type' => PERCENT, 'item_location' => 1]);
        }

        return $receivingId;
    }
}
