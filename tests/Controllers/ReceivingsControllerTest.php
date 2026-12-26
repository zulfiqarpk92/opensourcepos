<?php

declare(strict_types=1);

namespace Tests\Controllers;

use App\Models\Stock_location;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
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
