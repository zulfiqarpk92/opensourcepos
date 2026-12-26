<?php

declare(strict_types=1);

namespace Tests\Controllers;

use App\Models\Inventory;
use App\Models\Receiving;
use App\Models\Stock_location;
use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Config\Database;
use Config\OSPOS;
use Tests\Support\DatabaseBootstrapTrait;
use Tests\Support\EmployeeFixtureTrait;

class ReceivingsControllerTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use DatabaseBootstrapTrait;
    use FeatureTestTrait;
    use EmployeeFixtureTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $seedOnce    = true;
    protected $refresh     = false;
    protected $namespace   = 'App';

    private Stock_location $stock_location;

    protected function setUp(): void
    {
        $this->resetDatabaseOnce();
        parent::setUp();
        config(OSPOS::class)->update_settings();
        $this->stock_location = model(Stock_location::class);
    }

    protected function loginAsReceivingsEmployee(int $personId): void
    {
        $this->withSession([
            'person_id'  => $personId,
            'menu_group' => 'home',
        ]);
    }

    public function testGetSearch_ReturnsReceivingRows(): void
    {
        $this->loginAsReceivingsManager();
        [$supplierId, $company] = $this->createSupplier();
        $receivingId = $this->createReceiving($supplierId, '2026-03-05 10:00:00', lang('Sales.due'), [
            ['quantity' => '2.000', 'pack' => '10.000', 'price' => '5.00', 'discount' => '10.00', 'type' => PERCENT],
            ['quantity' => '1.000', 'pack' => '1.000', 'price' => '30.00', 'discount' => '5.00', 'type' => FIXED],
        ], ['40.00', '15.00']);

        $response = $this->get('/receivings/search', ['search' => $company, 'start_date' => '2026-03-01', 'end_date' => '2026-03-31']);

        $response->assertStatus(200);
        $json = json_decode($response->getJSON(), true);
        $this->assertSame(1, $json['total']);
        $this->assertCount(2, $json['rows']);
        $row = $json['rows'][0];
        $this->assertSame($receivingId, (int) $row['receiving_id']);
        $this->assertSame($company, $row['supplier']);
        $this->assertSame(to_quantity_decimals('3'), $row['quantity']);
        $this->assertSame(to_currency('115'), $row['total_amount']);
        $this->assertSame(to_currency('60'), $row['balance']);
        $this->assertStringContainsString("receivings/receipt/{$receivingId}", $row['receipt']);
        $this->assertStringContainsString("receivings/edit/{$receivingId}", $row['edit']);
        $this->assertStringContainsString("data-receiving-id=\"{$receivingId}\"", $row['fulledit']);
        $this->assertSame(to_currency('60'), $json['rows'][1]['balance']);
    }

    public function testGetSearch_FiltersByDatePaymentTypeAndReceipt(): void
    {
        $this->loginAsReceivingsManager();
        [$supplierId, $company] = $this->createSupplier();
        $line  = [['quantity' => '1.000', 'pack' => '1.000', 'price' => '10.00', 'discount' => '0.00', 'type' => FIXED]];
        $cash  = $this->createReceiving($supplierId, '2026-04-05 23:30:00', lang('Sales.cash'), $line);
        $due   = $this->createReceiving($supplierId, '2026-04-06 10:00:00', lang('Sales.due'), $line);
        $check = $this->createReceiving($supplierId, '2026-04-07 10:00:00', lang('Sales.check'), $line);

        $this->assertSame([$due, $cash], $this->searchIds(['search' => $company, 'start_date' => '2026-04-05', 'end_date' => '2026-04-06']));
        $this->assertSame([$due], $this->searchIds(['search' => $company, 'filters' => ['only_due']]));
        $this->assertSame([$check, $due], $this->searchIds(['search' => $company, 'filters' => ['only_due', 'only_check']]));
        $this->assertSame([$cash], $this->searchIds(['search' => "RECV {$cash}"]));
        $this->assertSame([], $this->searchIds(['search' => 'RECV abc']));
        $this->assertSame([$cash], $this->searchIds(['search' => $company, 'sort' => 'receiving_time', 'order' => 'asc', 'limit' => 1]));
    }

    public function testGetSearch_AcceptsEverySortColumn(): void
    {
        $this->loginAsReceivingsManager();

        foreach (receivingHeaders() as $header) {
            $response = $this->get('/receivings/search', ['sort' => array_key_first($header), 'order' => 'asc', 'limit' => 5]);
            $response->assertStatus(200);
        }
    }

    public function testGetSearch_RejectsUnknownSortColumn(): void
    {
        $this->loginAsReceivingsManager();
        [$supplierId, $company] = $this->createSupplier();
        $line  = [['quantity' => '1.000', 'pack' => '1.000', 'price' => '10.00', 'discount' => '0.00', 'type' => FIXED]];
        $newer = $this->createReceiving($supplierId, '2026-05-02 10:00:00', lang('Sales.cash'), $line);
        $older = $this->createReceiving($supplierId, '2026-05-01 10:00:00', lang('Sales.cash'), $line);

        $this->assertSame([$newer, $older], $this->searchIds(['search' => $company, 'sort' => 'employee_id, SLEEP(1)', 'order' => 'desc; DROP']));
    }

    public function testGetSearch_RejectsEmployeeWithoutReportsGrant(): void
    {
        $this->loginAsReceivingsEmployee($this->createEmployee(grants: [
            ['permission_id' => 'receivings', 'menu_group' => 'home'],
            ['permission_id' => 'receivings_stock', 'menu_group' => '--'],
        ]));

        $this->get('/receivings/search')->assertStatus(403);
        $this->get('/receivings/row/1')->assertStatus(403);
        $this->get('/receivings/manage')->assertRedirect();
    }

    public function testGetManage_ShowsReceivingsTable(): void
    {
        $this->loginAsReceivingsManager();

        $response = $this->get('/receivings/manage', ['start_date' => '2026-01-01";alert(1)//', 'end_date' => '2026-01-31']);

        $response->assertStatus(200);
        $response->assertSee("uniqueId: 'receiving_id'");
        $response->assertSee('No Receivings to display.');
        $response->assertSee('edit_receiving_form');
        $this->assertStringNotContainsString('";alert(1)', $response->getBody());
    }

    public function testGetIndex_LinksToReceivingsList(): void
    {
        $this->loginAsReceivingsManager();

        $this->get('/receivings')->assertSee('receivings_takings_button');
    }

    public function testGetRow_ReturnsNotFoundForUnknownReceiving(): void
    {
        $this->loginAsReceivingsManager();
        [$supplierId] = $this->createSupplier();
        $receivingId  = $this->createReceiving($supplierId, '2026-06-01 10:00:00', lang('Sales.cash'), [
            ['quantity' => '1.000', 'pack' => '1.000', 'price' => '10.00', 'discount' => '0.00', 'type' => FIXED],
        ]);

        $response = $this->get("/receivings/row/{$receivingId}");
        $response->assertStatus(200);
        $this->assertSame($receivingId, (int) json_decode($response->getJSON(), true)['receiving_id']);
        $this->get('/receivings/row/99999999')->assertStatus(404);
    }

    public function testPostComplete_UpdatesCostPrice(): void
    {
        $this->loginAsReceivingsManager();
        $itemId = $this->createItem(['cost_price' => '100.00', 'unit_price' => '150.00'], '5');

        $this->setReceivingSettings(['receiving_calculate_new_price' => '1']);
        $receivingId = $this->receive($itemId, '3', '120.00');

        $this->assertSame(['120.00', '170.00'], $this->itemPrices($itemId));
        $this->assertSame(8.0, $this->stock($itemId));
        $this->assertSame([['3.000', 'RECV ' . $receivingId, 'receiving', $receivingId]], $this->inventoryRows($itemId));
        $line = Database::connect()->table('receivings_items')->where('receiving_id', $receivingId)->get()->getRowArray();
        $this->assertSame(['100.00', '120.00'], [$line['item_cost_price'], $line['item_unit_price']]);

        $this->receive($itemId, '1', '90.00');
        $this->assertSame(['90.00', '140.00'], $this->itemPrices($itemId));

        $this->setReceivingSettings(['receiving_calculate_new_price' => '0']);
        $this->receive($itemId, '1', '95.00');
        $this->assertSame(['95.00', '140.00'], $this->itemPrices($itemId));
    }

    public function testPostComplete_AveragesCostPrice(): void
    {
        $this->loginAsReceivingsManager();
        $this->setReceivingSettings(['receiving_calculate_average_price' => '1', 'receiving_calculate_new_price' => '1']);
        $itemId = $this->createItem(['cost_price' => '100.00', 'unit_price' => '150.00'], '5');

        $this->receive($itemId, '5', '120.00');
        $this->assertSame(['110.00', '150.00'], $this->itemPrices($itemId));

        $oversold = $this->createItem(['cost_price' => '100.00', 'unit_price' => '150.00'], '-5');
        $this->receive($oversold, '5', '120.00');
        $this->assertSame(['100.00', '150.00'], $this->itemPrices($oversold));
        $this->assertSame(0.0, $this->stock($oversold));
    }

    public function testPostComplete_ReturnReducesStockOnce(): void
    {
        $this->loginAsReceivingsManager();
        $this->setReceivingSettings(['receiving_calculate_new_price' => '1']);
        $itemId      = $this->createItem(['cost_price' => '50.00', 'unit_price' => '80.00', 'receiving_quantity' => '10'], '5');
        $receivingId = $this->receive($itemId, '1.5', '60.00', '10');
        $this->assertSame(20.0, $this->stock($itemId));

        Database::connect()->table('items')->where('item_id', $itemId)->update(['cost_price' => '70.00', 'unit_price' => '90.00']);
        $this->step('/receivings/changeMode', ['mode' => 'return']);
        $this->step('/receivings/add', ['item' => "RECV {$receivingId}"]);
        $returnId = $this->complete();

        $this->assertSame(5.0, $this->stock($itemId));
        $this->assertSame(['-15.000', 'RECV ' . $returnId, 'receiving', $returnId], $this->inventoryRows($itemId)[1]);
        $this->assertSame(['70.00', '90.00'], $this->itemPrices($itemId));
    }

    public function testPostAdd_ReturnsItemKitQuantitiesAsNegative(): void
    {
        $this->loginAsReceivingsManager();
        $db     = Database::connect();
        $itemId = $this->createItem([], '5');
        $db->table('item_kits')->insert(['name' => 'Kit ' . uniqid(), 'description' => '']);
        $kitId = (int) $db->insertID();
        $db->table('item_kit_items')->insert(['item_kit_id' => $kitId, 'item_id' => $itemId, 'quantity' => 2, 'kit_sequence' => 0]);

        $this->step('/receivings/changeMode', ['mode' => 'return']);
        $this->step('/receivings/add', ['item' => "KIT {$kitId}"]);
        $this->complete();

        $this->assertSame(3.0, $this->stock($itemId));
    }

    public function testPostAdd_RejectsUnknownReturnReceipt(): void
    {
        $this->loginAsReceivingsManager();
        $this->step('/receivings/changeMode', ['mode' => 'return']);

        $this->step('/receivings/add', ['item' => 'RECV abc'])->assertSee(lang('Receivings.unable_to_add_item'));
    }

    public function testPostComplete_KeepsTemporaryItemWithoutStock(): void
    {
        $this->loginAsReceivingsManager();
        $itemId = $this->createItem(['item_type' => ITEM_TEMP, 'stock_type' => HAS_NO_STOCK, 'receiving_quantity' => '0', 'cost_price' => '25.00'], '0');

        $this->get('/receivings');
        $this->assertSame(1, $_SESSION['allow_temp_items']);
        $this->withSession($_SESSION);

        $this->step('/receivings/add', ['item' => (string) $itemId]);
        $this->assertSame(25.0, (float) $_SESSION['recv_cart'][1]['total']);
        $this->assertTrue((bool) $_SESSION['recv_cart'][1]['allow_alt_description']);
        $receivingId = $this->complete();

        $this->assertSame(1, Database::connect()->table('receivings_items')->where(['receiving_id' => $receivingId, 'item_id' => $itemId])->countAllResults());
        $this->assertSame(0, (int) Database::connect()->table('items')->where('item_id', $itemId)->get()->getRow()->deleted);
        $this->assertSame([], $this->inventoryRows($itemId));
        $this->assertSame(0.0, $this->stock($itemId));
    }

    public function testPostComplete_RollsBackWhenSaveFails(): void
    {
        $this->loginAsReceivingsManager();
        $itemId    = $this->createItem([], '5');
        $inventory = new class () extends Inventory {
            public function insert($row = null, bool $returnID = true)
            {
                return false;
            }
        };
        Factories::injectMock('models', Inventory::class, $inventory);
        $before = Database::connect()->table('receivings')->countAllResults();

        $this->step('/receivings/add', ['item' => (string) $itemId]);
        $response = $this->step('/receivings/complete', ['payment_type' => lang('Sales.cash')]);

        $response->assertSee(lang('Receivings.transaction_failed'));
        $this->assertSame($before, Database::connect()->table('receivings')->countAllResults());
        $this->assertSame(5.0, $this->stock($itemId));
        $this->assertCount(1, $_SESSION['recv_cart']);
        $this->assertSame(0, Database::connect()->transDepth);
    }

    public function testPostEdit_ReappliesStockDifference(): void
    {
        $this->loginAsReceivingsManager();
        $this->setReceivingSettings(['receiving_calculate_new_price' => '1']);
        [$supplierId] = $this->createSupplier();
        $edited  = $this->createItem(['cost_price' => '10.00', 'unit_price' => '15.00', 'receiving_quantity' => '10'], '5');
        $removed = $this->createItem([], '5');
        $added   = $this->createItem([], '5');

        $receivingId = $this->createReceiving($supplierId, '2026-02-03 09:15:00', lang('Sales.due'), []);
        $db = Database::connect();
        $db->table('receivings')->where('receiving_id', $receivingId)->update(['comment' => 'Bob&#39;s van', 'reference' => 'INV-7']);
        $line = ['receiving_id' => $receivingId, 'item_cost_price' => '10.00', 'item_location' => 1, 'discount' => '0', 'discount_type' => FIXED];
        $db->table('receivings_items')->insertBatch([
            $line + ['item_id' => $edited, 'line' => 1, 'quantity_purchased' => '1.500', 'receiving_quantity' => '2.000', 'item_unit_price' => '9.00'],
            $line + ['item_id' => $removed, 'line' => 2, 'quantity_purchased' => '4.000', 'receiving_quantity' => '1.000', 'item_unit_price' => '0.00'],
        ]);

        $form = $this->step("/receivings/edit/{$receivingId}");
        $form->assertSee('editing_receiving');
        $form->assertSee("RECV {$receivingId}");
        $form->assertSee('value="2026-02-03"');
        $this->assertMatchesRegularExpression('/<option value="' . preg_quote(lang('Sales.due'), '/') . '"\s+selected/', $form->getBody());
        $this->assertMatchesRegularExpression('/<option value="2[^"]*"\s+selected[^>]*>x2/', $form->getBody());
        $this->assertSame([1.5, 4.0], array_map('floatval', array_column($_SESSION['recv_cart'], 'quantity')));
        $this->assertSame(0.0, (float) $_SESSION['recv_cart'][2]['price']);
        $this->assertSame([5.0, 5.0], [$this->stock($edited), $this->stock($removed)]);

        $this->step('/receivings/editItem/1', ['price' => '9.00', 'quantity' => '3', 'discount' => '0', 'discount_type' => (string) FIXED, 'receiving_quantity' => '2', 'description' => '']);
        unset($_SESSION['recv_cart'][2]);
        $this->withSession($_SESSION);
        $this->step('/receivings/add', ['item' => (string) $added]);
        $this->assertSame($receivingId, $this->complete(['payment_type' => lang('Sales.due'), 'receiving_date' => '2026-02-03']));

        $this->assertSame([8.0, 1.0, 6.0], [$this->stock($edited), $this->stock($removed), $this->stock($added)]);
        $this->assertSame([
            ['-3.000', "Deleting receiving {$receivingId}", 'receiving', $receivingId],
            ['6.000', "RECV {$receivingId}", 'receiving', $receivingId],
        ], $this->inventoryRows($edited));
        $this->assertSame(['10.00', '15.00'], $this->itemPrices($edited));
        $lines = $db->table('receivings_items')->where('receiving_id', $receivingId)->orderBy('line')->get()->getResultArray();
        $this->assertSame([$edited, $added], array_map('intval', array_column($lines, 'item_id')));
        $receiving = $db->table('receivings')->where('receiving_id', $receivingId)->get()->getRowArray();
        $this->assertSame(['2026-02-03 09:15:00', '1', lang('Sales.due'), "Bob's van", 'INV-7', (string) $supplierId], [
            $receiving['receiving_time'], $receiving['employee_id'], $receiving['payment_type'], $receiving['comment'], $receiving['reference'], $receiving['supplier_id'],
        ]);
        $this->assertArrayNotHasKey('recv_id', $_SESSION);
    }

    public function testPostEdit_UpdatesCostWhenLinePriceChanges(): void
    {
        $this->loginAsReceivingsManager();
        $this->setReceivingSettings(['receiving_calculate_new_price' => '1']);
        $itemId      = $this->createItem(['cost_price' => '10.00', 'unit_price' => '15.00'], '5');
        $receivingId = $this->receive($itemId, '5', '12.00');
        $this->assertSame(['12.00', '17.00'], $this->itemPrices($itemId));

        $this->editPrice($receivingId, '13.00');
        $this->assertSame(['13.00', '18.00'], $this->itemPrices($itemId));

        $this->setReceivingSettings(['receiving_calculate_average_price' => '1']);
        $averaged    = $this->createItem(['cost_price' => '10.00', 'unit_price' => '15.00'], '5');
        $receivingId = $this->receive($averaged, '5', '20.00');
        $this->assertSame(['15.00', '15.00'], $this->itemPrices($averaged));

        $this->editPrice($receivingId, '12.00');
        $this->assertSame(['11.00', '15.00'], $this->itemPrices($averaged));
        $this->assertSame(10.0, $this->stock($averaged));
    }

    public function testPostEdit_CancelLeavesReceivingUnchanged(): void
    {
        $this->loginAsReceivingsManager();
        $itemId      = $this->createItem([], '5');
        $receivingId = $this->receive($itemId, '2', '10.00');

        $this->step("/receivings/edit/{$receivingId}");
        $this->step('/receivings/cancelReceiving');

        $this->assertArrayNotHasKey('recv_id', $_SESSION);
        $this->assertSame(7.0, $this->stock($itemId));
        $this->assertSame(1, Database::connect()->table('receivings_items')->where('receiving_id', $receivingId)->countAllResults());
    }

    public function testPostEdit_RollsBackWhenSaveFails(): void
    {
        $this->loginAsReceivingsManager();
        $itemId      = $this->createItem([], '5');
        $receivingId = $this->receive($itemId, '2', '10.00');
        $this->step("/receivings/edit/{$receivingId}");

        // The first insert takes the old stock back, the second one adds the new stock
        Factories::injectMock('models', Inventory::class, new class () extends Inventory {
            private int $inserts = 0;

            public function insert($row = null, bool $returnID = true)
            {
                return ++$this->inserts > 1 ? false : parent::insert($row, $returnID);
            }
        });
        $this->step('/receivings/complete', ['payment_type' => lang('Sales.cash')])->assertSee(lang('Receivings.transaction_failed'));

        $this->assertSame(7.0, $this->stock($itemId));
        $this->assertCount(1, $this->inventoryRows($itemId));
        $this->assertSame(1, Database::connect()->table('receivings_items')->where('receiving_id', $receivingId)->countAllResults());
        $this->assertSame($receivingId, $_SESSION['recv_id']);
    }

    public function testPostEdit_RejectsUnauthorizedEmployee(): void
    {
        $this->loginAsReceivingsManager();
        $receivingId = $this->receive($this->createItem([], '5'), '2', '10.00');
        $_SESSION    = [];

        $this->loginAsReceivingsEmployee($this->createEmployee(grants: [
            ['permission_id' => 'receivings', 'menu_group' => 'home'],
            ['permission_id' => 'receivings_stock', 'menu_group' => '--'],
        ]));
        $this->post("/receivings/edit/{$receivingId}")->assertRedirect();

        $location = ['location_name' => 'RecvOther_' . bin2hex(random_bytes(8)), 'deleted' => 0];
        $this->assertTrue($this->stock_location->saveValue($location, NEW_ENTRY));
        $this->loginAsReceivingsEmployee($this->createEmployee(grants: [
            ['permission_id' => 'receivings', 'menu_group' => 'home'],
            ['permission_id' => 'receivings_' . $location['location_name'], 'menu_group' => '--'],
            ['permission_id' => 'reports_receivings', 'menu_group' => '--'],
        ]));
        $this->step("/receivings/edit/{$receivingId}")->assertSee(lang('Receivings.not_authorized'));
        $this->assertArrayNotHasKey('recv_id', $_SESSION);
    }

    public function testPostComplete_UsesChosenDate(): void
    {
        $this->loginAsReceivingsManager();
        [$supplierId, $company] = $this->createSupplier();
        $itemId = $this->createItem([], '5');

        $this->step('/receivings/selectSupplier', ['supplier' => (string) $supplierId]);
        $this->step('/receivings/setReceivingDate', ['receiving_date' => '2026-01-20']);
        $this->step('/receivings/add', ['item' => (string) $itemId])->assertSee('value="2026-01-20"');
        $receivingId = $this->complete();

        $this->assertSame([$receivingId], $this->searchIds(['search' => $company, 'start_date' => '2026-01-20', 'end_date' => '2026-01-20']));
        $this->assertSame(['2026-01-20'], $this->reportDates($receivingId, '2026-01-20'));

        $this->step("/receivings/edit/{$receivingId}");
        $this->complete(['receiving_date' => '2026-01-22']);

        $this->assertSame([], $this->searchIds(['search' => $company, 'start_date' => '2026-01-20', 'end_date' => '2026-01-20']));
        $this->assertSame([$receivingId], $this->searchIds(['search' => $company, 'start_date' => '2026-01-22', 'end_date' => '2026-01-22']));
        $this->assertSame(['2026-01-22'], $this->reportDates($receivingId, '2026-01-22'));
    }

    public function testPostComplete_RejectsInvalidDate(): void
    {
        $this->loginAsReceivingsManager();
        $itemId = $this->createItem([], '5');
        $this->step('/receivings/add', ['item' => (string) $itemId]);

        $this->step('/receivings/complete', ['payment_type' => lang('Sales.cash'), 'receiving_date' => '2026-02-31'])->assertSee(lang('Receivings.date_required'));

        $this->assertSame(5.0, $this->stock($itemId));
    }

    public function testPostSave_UpdatesPaymentTypeAndRejectsInvalidDate(): void
    {
        $this->loginAsReceivingsManager();
        [$supplierId] = $this->createSupplier();
        $receivingId  = $this->createReceiving($supplierId, '2026-02-03 09:15:00', lang('Sales.due'), []);
        $this->get("/receivings/edit/{$receivingId}")->assertSee('payment_type');

        $fields   = ['supplier_id' => (string) $supplierId, 'payment_type' => lang('Sales.cash'), 'comment' => '', 'reference' => ''];
        $rejected = $this->post("/receivings/save/{$receivingId}", $fields + ['date' => 'not a date']);
        $this->assertFalse(json_decode($rejected->getJSON(), true)['success']);

        $saved = $this->post("/receivings/save/{$receivingId}", $fields + ['date' => to_datetime(strtotime('2026-02-04 10:00:00'))]);
        $this->assertTrue(json_decode($saved->getJSON(), true)['success']);
        $receiving = Database::connect()->table('receivings')->where('receiving_id', $receivingId)->get()->getRowArray();
        $this->assertSame([lang('Sales.cash'), '2026-02-04 10:00:00'], [$receiving['payment_type'], $receiving['receiving_time']]);
    }

    private function editPrice(int $receivingId, string $price): void
    {
        $this->step("/receivings/edit/{$receivingId}");
        $this->step('/receivings/editItem/1', ['price' => $price, 'quantity' => '5', 'discount' => '0', 'discount_type' => (string) FIXED, 'receiving_quantity' => '1', 'description' => '']);
        $this->complete();
    }

    /**
     * @return list<string>
     */
    private function reportDates(int $receivingId, string $date): array
    {
        $db = Database::connect();
        $db->query('DROP TEMPORARY TABLE IF EXISTS ' . $db->prefixTable('receivings_items_temp'));
        model(Receiving::class)->create_temp_table(['start_date' => $date, 'end_date' => $date]);

        return array_column($db->table('receivings_items_temp')->where('receiving_id', $receivingId)->get()->getResultArray(), 'receiving_date');
    }

    private function step(string $uri, array $params = []): TestResponse
    {
        $response = $this->post($uri, $params);
        $response->assertStatus(200);
        $this->withSession($_SESSION);

        return $response;
    }

    private function receive(int $itemId, string $quantity, string $price, string $pack = '1'): int
    {
        $this->step('/receivings/add', ['item' => (string) $itemId]);
        $this->step('/receivings/editItem/1', [
            'price'              => $price,
            'quantity'           => $quantity,
            'discount'           => '0',
            'discount_type'      => (string) FIXED,
            'receiving_quantity' => $pack,
            'description'        => '',
        ]);

        return $this->complete();
    }

    private function complete(array $params = []): int
    {
        $this->step('/receivings/complete', $params + ['payment_type' => lang('Sales.cash')])->assertSee('receivings_takings_button');

        return (int) Database::connect()->table('receivings')->selectMax('receiving_id')->get()->getRow()->receiving_id;
    }

    private function setReceivingSettings(array $settings): void
    {
        $config           = config(OSPOS::class);
        $config->settings = $settings + ['quantity_decimals' => '3'] + $config->settings;
    }

    private function createItem(array $fields, string $stock): int
    {
        $db = Database::connect();
        $db->table('items')->insert($fields + ['name' => 'Recv Item ' . uniqid(), 'category' => 'Test', 'description' => '', 'cost_price' => '10.00', 'unit_price' => '15.00', 'receiving_quantity' => '1']);
        $itemId = (int) $db->insertID();
        $db->table('item_quantities')->insert(['item_id' => $itemId, 'location_id' => 1, 'quantity' => $stock]);

        return $itemId;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function itemPrices(int $itemId): array
    {
        $item = Database::connect()->table('items')->where('item_id', $itemId)->get()->getRowArray();

        return [$item['cost_price'], $item['unit_price']];
    }

    private function stock(int $itemId): float
    {
        return (float) Database::connect()->table('item_quantities')->where(['item_id' => $itemId, 'location_id' => 1])->get()->getRow()->quantity;
    }

    /**
     * @return list<array{0: string, 1: string, 2: string, 3: int}>
     */
    private function inventoryRows(int $itemId): array
    {
        $rows = Database::connect()->table('inventory')->where('trans_items', $itemId)->orderBy('trans_id')->get()->getResultArray();

        return array_map(static fn (array $row): array => [$row['trans_inventory'], $row['trans_comment'], $row['source'], (int) $row['source_id']], $rows);
    }

    private function loginAsReceivingsManager(): void
    {
        $this->loginAsReceivingsEmployee($this->createEmployee(grants: [
            ['permission_id' => 'receivings', 'menu_group' => 'home'],
            ['permission_id' => 'receivings_stock', 'menu_group' => '--'],
            ['permission_id' => 'reports_receivings', 'menu_group' => '--'],
        ]));
    }

    /**
     * @return list<int>
     */
    private function searchIds(array $params): array
    {
        $response = $this->get('/receivings/search', $params);
        $response->assertStatus(200);
        $rows = json_decode($response->getJSON(), true)['rows'];

        return array_map('intval', array_column(array_slice($rows, 0, -1), 'receiving_id'));
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function createSupplier(): array
    {
        $db      = Database::connect();
        $company = 'RecvCo' . bin2hex(random_bytes(6));

        $db->table('people')->insert(['first_name' => 'Recv', 'last_name' => 'Supplier', 'phone_number' => '', 'email' => $company . '@test.com']);
        $supplierId = (int) $db->insertID();
        $db->table('suppliers')->insert(['person_id' => $supplierId, 'company_name' => $company, 'agency_name' => '', 'category' => GOODS_SUPPLIER, 'deleted' => 0]);

        return [$supplierId, $company];
    }

    /**
     * @param list<array{quantity: string, pack: string, price: string, discount: string, type: int}> $lines
     * @param list<string>                                                                            $payments
     */
    private function createReceiving(int $supplierId, string $time, string $paymentType, array $lines, array $payments = []): int
    {
        $db = Database::connect();

        $db->table('receivings')->insert(['receiving_time' => $time, 'supplier_id' => $supplierId, 'employee_id' => 1, 'comment' => '', 'payment_type' => $paymentType]);
        $receivingId = (int) $db->insertID();

        foreach ($lines as $index => $line) {
            $db->table('items')->insert(['name' => 'Recv Item ' . uniqid(), 'category' => 'Test', 'description' => '', 'cost_price' => 1, 'unit_price' => 1]);
            $db->table('receivings_items')->insert([
                'receiving_id'       => $receivingId,
                'item_id'            => (int) $db->insertID(),
                'line'               => $index + 1,
                'quantity_purchased' => $line['quantity'],
                'receiving_quantity' => $line['pack'],
                'item_cost_price'    => 1,
                'item_unit_price'    => $line['price'],
                'discount'           => $line['discount'],
                'discount_type'      => $line['type'],
                'item_location'      => 1,
            ]);
        }

        foreach ($payments as $amount) {
            $db->table('suppliers_payments')->insert(['supplier_id' => $supplierId, 'receiving_id' => $receivingId, 'amount_tendered' => $amount, 'payment_date' => $time]);
        }

        return $receivingId;
    }

    public function testPostChangeMode_RejectsUnauthorizedDestination(): void
    {
        $suffixA = bin2hex(random_bytes(8));
        $suffixB = bin2hex(random_bytes(8));

        $locationA = ['location_name' => "RecvAuth_{$suffixA}", 'deleted' => 0];
        $this->assertTrue($this->stock_location->saveValue($locationA, NEW_ENTRY));

        $locationB = ['location_name' => "RecvUnauth_{$suffixB}", 'deleted' => 0];
        $this->assertTrue($this->stock_location->saveValue($locationB, NEW_ENTRY));

        $locAId = (int) $locationA['location_id'];
        $locBId = (int) $locationB['location_id'];

        $personId = $this->createEmployee(
            grants: [
                ['permission_id' => 'receivings', 'menu_group' => 'home'],
                ['permission_id' => 'receivings_' . $locationA['location_name'], 'menu_group' => 'home'],
            ]
        );
        $this->loginAsReceivingsEmployee($personId);

        $response = $this->post('/receivings/changeMode', [
            'stock_source'      => $locAId,
            'stock_destination' => $locBId,
            'mode'              => 'requisition',
        ]);

        $response->assertStatus(200);
        $this->assertNotEquals((string) $locBId, Services::session()->get('recv_stock_destination'));
    }

    public function testPostChangeMode_AcceptsAuthorizedDestination(): void
    {
        $suffix = bin2hex(random_bytes(8));

        $locationA = ['location_name' => "RecvAllowed_{$suffix}", 'deleted' => 0];
        $this->assertTrue($this->stock_location->saveValue($locationA, NEW_ENTRY));

        $locAId = (int) $locationA['location_id'];

        $personId = $this->createEmployee(
            grants: [
                ['permission_id' => 'receivings', 'menu_group' => 'home'],
                ['permission_id' => 'receivings_' . $locationA['location_name'], 'menu_group' => 'home'],
            ]
        );
        $this->loginAsReceivingsEmployee($personId);

        $response = $this->post('/receivings/changeMode', [
            'stock_source'      => $locAId,
            'stock_destination' => $locAId,
            'mode'              => 'normal',
        ]);

        $response->assertStatus(200);
        $this->assertEquals((string) $locAId, Services::session()->get('recv_stock_destination'));
    }
}
