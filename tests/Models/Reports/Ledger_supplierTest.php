<?php

declare(strict_types=1);

namespace Tests\Models\Reports;

use App\Models\Reports\Ledger_supplier;
use App\Models\Supplier;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Database;
use Tests\Support\DatabaseBootstrapTrait;
use Tests\Support\ItemFixtureTrait;

final class Ledger_supplierTest extends CIUnitTestCase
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

        bcscale(2);
    }

    public function testGetData_MatchesOutstandingBalance(): void
    {
        $db = Database::connect();
        $db->table('people')->insert(['first_name' => 'Ledger', 'last_name' => 'Supplier']);
        $supplierId = (int) $db->insertID();
        $db->table('suppliers')->insert(['person_id' => $supplierId, 'company_name' => 'Ledger Supplier', 'init_balance' => '-40.00']);

        $this->addReceiving($supplierId, '2031-01-31 23:59:59', [[1, 1, 100]]);
        $receivingId = $this->addReceiving($supplierId, '2031-02-02 10:00:00', [[2, 12, 5, 20, FIXED], [1, 1, 200, 10, PERCENT]], 'INV-7');
        $returnId    = $this->addReceiving($supplierId, '2031-02-03 10:00:00', [[-1, 1, 30]]);

        foreach ([[$receivingId, '70', '2031-02-02 09:00:00', 'CHQ', 'first'], [$receivingId, '80', '2031-02-10 09:00:00', null, null], [0, '-15', '2031-02-28 23:59:59', null, 'back'], [0, '500', '2031-03-01 00:00:00', null, null]] as [$against, $amount, $time, $reference, $comments]) {
            $db->table('suppliers_payments')->insert(['supplier_id' => $supplierId, 'receiving_id' => $against, 'amount_tendered' => $amount, 'payment_date' => $time, 'reference' => $reference, 'comments' => $comments]);
        }

        $ledger   = model(Ledger_supplier::class)->getData(['supplier_id' => $supplierId, 'start_date' => '2031-02-01', 'end_date' => '2031-02-28']);
        $supplier = model(Supplier::class);

        $this->assertSame(['60.00', '175.00'], [$ledger['opening'], $ledger['closing']]);
        $this->assertSame($ledger['opening'], $supplier->getOutstandingBalance($supplierId, '2031-01-31 23:59:59'));
        $this->assertSame($ledger['closing'], $supplier->getOutstandingBalance($supplierId, '2031-02-28 23:59:59'));
        $this->assertSame(["RECV {$receivingId} / INV-7", 'CHQ - first', "RECV {$returnId}", '', 'back'], [
            $ledger['entries'][0]['voucher'],
            $ledger['entries'][1]['comment'],
            $ledger['entries'][2]['voucher'],
            $ledger['entries'][3]['comment'],
            $ledger['entries'][4]['comment'],
        ]);
        $this->assertSame([[24.0, 100.0], [1.0, 180.0]], array_map(static fn (array $item): array => [(float) $item['quantity'], (float) $item['total']], $ledger['entries'][0]['items']));
        $this->assertSame(["RECV {$receivingId}", null], [$ledger['entries'][3]['against'], $ledger['entries'][4]['against'] ?? null]);
    }

    private function addReceiving(int $supplierId, string $time, array $lines, ?string $reference = null): int
    {
        $db = Database::connect();
        $db->table('receivings')->insert(['receiving_time' => $time, 'supplier_id' => $supplierId, 'employee_id' => 1, 'comment' => '', 'reference' => $reference]);
        $receivingId = (int) $db->insertID();

        foreach ($lines as $index => $line) {
            $db->table('receivings_items')->insert(['receiving_id' => $receivingId, 'item_id' => $this->createTestItem(), 'line' => $index + 1, 'quantity_purchased' => $line[0], 'receiving_quantity' => $line[1], 'item_unit_price' => $line[2], 'discount' => $line[3] ?? 0, 'discount_type' => $line[4] ?? PERCENT, 'item_cost_price' => 0, 'item_location' => 1]);
        }

        return $receivingId;
    }
}
