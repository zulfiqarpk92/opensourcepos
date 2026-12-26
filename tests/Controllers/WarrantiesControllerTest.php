<?php

declare(strict_types=1);

namespace Tests\Controllers;

use App\Models\Warranty;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use Config\OSPOS;
use Config\Services;
use Tests\Support\DatabaseBootstrapTrait;
use Tests\Support\EmployeeFixtureTrait;
use Tests\Support\ItemFixtureTrait;

/**
 * @internal
 */
final class WarrantiesControllerTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use DatabaseBootstrapTrait;
    use FeatureTestTrait;
    use EmployeeFixtureTrait;
    use ItemFixtureTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $seedOnce    = true;
    protected $refresh     = false;
    protected $namespace   = 'App';
    private int $employeeId;
    private ?int $supplierId = null;

    protected function setUp(): void
    {
        $this->resetDatabaseOnce();

        parent::setUp();

        config(OSPOS::class)->update_settings();
        $this->employeeId = $this->loginWithGrant('warranties');
    }

    public function testGetIndex_RequiresGrant(): void
    {
        $this->get('/warranties')->assertStatus(200);
        $home = $this->get('/home');
        $home->assertStatus(200);
        $this->assertStringContainsString('warranties.svg', $home->getBody());

        // View data stays in the shared renderer between two test requests
        Services::resetSingle('renderer');
        $this->loginWithGrant('customers');
        $home = $this->get('/home');
        $home->assertStatus(200);
        $this->assertStringContainsString('customers.svg', $home->getBody());
        $this->assertStringNotContainsString('warranties.svg', $home->getBody());
        $this->assertStringContainsString('no_access/warranties', $this->get('/warranties')->getRedirectUrl());
    }

    public function testGetSearch_AppliesFilters(): void
    {
        $supplierId = $this->createSupplier();
        $serial     = 'SRC' . uniqid();
        $this->saveClaim(['serial_number' => $serial, 'status' => 'rejected']);
        $claimId    = $this->saveClaim(['serial_number' => $serial, 'supplier_id' => $supplierId]);

        $result = $this->getJson('/warranties/search', ['search' => $serial, 'limit' => '25', 'offset' => '0', 'filters' => ['sent', 'unknown'], 'supplier_id' => (string) $supplierId]);

        $this->assertSame([1, $claimId], [$result['total'], (int) $result['rows'][0]['warranty_id']]);
        $this->assertStringContainsString('label-info', $result['rows'][0]['status']);
        $this->assertStringContainsString("warranties/view/{$claimId}", $result['rows'][0]['receive']);
        $this->assertSame(2, $this->getJson('/warranties/search', ['search' => $serial])['total']);
    }

    public function testGetRow_RejectsUnknownId(): void
    {
        $this->get('/warranties/row/999999')->assertStatus(404);
        $this->get('/warranties/view/999999')->assertStatus(404);
    }

    public function testGetView_PrefillsFromSerial(): void
    {
        $serial = 'VIEW' . uniqid();
        $saleId = $this->createSale($serial);

        $body = $this->get('/warranties/view/-1', ['serial' => $serial])->getBody();

        $this->assertStringContainsString("value=\"{$serial}\"", $body);
        $this->assertStringContainsString("value=\"{$saleId}\"", $body);
    }

    public function testGetLookupSerial_ReturnsSaleAndOpenClaim(): void
    {
        $serial = 'LOOK' . uniqid();
        $this->assertSame(['success' => true, 'sale' => null, 'open_claim' => null], $this->getJson('/warranties/lookupSerial', ['serial' => $serial]));

        $saleId  = $this->createSale($serial);
        $claimId = $this->saveClaim(['serial_number' => $serial]);

        $result = $this->getJson('/warranties/lookupSerial', ['serial' => " {$serial} "]);
        $this->assertSame([$saleId, $claimId], [(int) $result['sale']['sale_id'], (int) $result['open_claim']['warranty_id']]);
        $this->assertNull($this->getJson('/warranties/lookupSerial', ['serial' => $serial, 'warranty_id' => (string) $claimId])['open_claim']);
        $this->assertFalse($this->getJson('/warranties/lookupSerial', ['serial' => ' '])['success']);
    }

    public function testPostSave_StoresNewClaim(): void
    {
        $itemId = $this->createTestItem();
        $result = $this->postClaim([
            'serial_number'     => ' <b>NEW</b>' . uniqid(),
            'employee_id'       => '1',
            'item_id'           => (string) $itemId,
            'item_name'         => 'Label | 500',
            'issue_description' => "Doesn't start & smells",
            'additional_cost'   => '',
        ]);

        $this->assertTrue($result['success']);
        $this->assertStringNotContainsString('<b>', $result['message']);
        $claim    = model(Warranty::class)->getInfo((int) $result['id']);
        $itemName = $this->db->table('items')->where('item_id', $itemId)->get()->getRow()->name;
        $this->assertSame([$itemName, "Doesn't start & smells", '0.00', 'sent'], [$claim->item_name, $claim->issue_description, $claim->additional_cost, $claim->status]);
        $this->assertSame($this->employeeId, (int) $claim->employee_id);
        $this->assertSame([null, null, null], [$claim->received_date, $claim->received_employee_id, $claim->customer_id]);
    }

    public function testPostSave_TracksReceiptThroughLifecycle(): void
    {
        $serial  = 'LIFE' . uniqid();
        $claimId = $this->saveClaim(['serial_number' => $serial]);
        $created = model(Warranty::class)->getInfo($claimId);

        $receiverId = $this->loginWithGrant('warranties');
        $this->saveClaim(['serial_number' => $serial, 'status' => 'fulfilled', 'received_date' => $this->formatDate('2026-02-03 10:15:00'), 'additional_cost' => '12.5', 'resolution_notes' => 'New board'], $claimId);
        $received = model(Warranty::class)->getInfo($claimId);
        $this->assertSame(['2026-02-03 10:15:00', '12.50', 'New board'], [$received->received_date, $received->additional_cost, $received->resolution_notes]);
        $this->assertSame([$receiverId, $this->employeeId], [(int) $received->received_employee_id, (int) $received->employee_id]);

        $this->loginWithGrant('warranties');
        $this->saveClaim(['serial_number' => $serial, 'status' => 'partial', 'sent_date' => ''], $claimId);
        $edited = model(Warranty::class)->getInfo($claimId);
        $this->assertSame(['2026-02-03 10:15:00', $created->sent_date, $receiverId], [$edited->received_date, $edited->sent_date, (int) $edited->received_employee_id]);

        $this->saveClaim(['serial_number' => $serial], $claimId);
        $reopened = model(Warranty::class)->getInfo($claimId);
        $this->assertSame(['sent', null, null], [$reopened->status, $reopened->received_date, $reopened->received_employee_id]);
    }

    public function testPostSave_RejectsSecondOpenClaim(): void
    {
        $serial   = 'TWO' . uniqid();
        $claimId  = $this->saveClaim(['serial_number' => $serial]);
        $closedId = $this->saveClaim(['serial_number' => $serial . 'B', 'status' => 'rejected']);

        $this->assertFalse($this->postClaim(['serial_number' => $serial, 'status' => 'fulfilled'])['success']);
        $result = $this->postClaim(['serial_number' => $serial]);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString((string) $claimId, $result['message']);
        $this->assertFalse($this->postClaim(['serial_number' => $serial], $closedId)['success']);
        $this->saveClaim(['serial_number' => $serial], $claimId);
    }

    public function testPostSave_RejectsInvalidClaims(): void
    {
        $serial = 'BAD' . uniqid();

        foreach ([
            ['serial_number' => ' '],
            ['serial_number' => str_repeat('x', 65)],
            ['supplier_id' => ''],
            ['supplier_id' => '999999'],
            ['issue_description' => ' '],
            ['status' => 'lost'],
            ['additional_cost' => '-1'],
            ['additional_cost' => 'abc'],
            ['sent_date' => 'tomorrow'],
            ['sent_date' => $this->formatDate('+2 days')],
            ['received_date' => $this->formatDate('2026-02-03 10:15:00')],
            ['customer_name' => 'Nobody Known'],
            ['status' => 'fulfilled', 'received_date' => 'x'],
        ] as $fields) {
            $this->assertFalse($this->postClaim($fields + ['serial_number' => $serial])['success'], json_encode($fields));
        }

        $this->assertFalse($this->postClaim(['serial_number' => $serial], 999999)['success']);
        $this->assertSame(0, model(Warranty::class)->getFoundRows($serial, []));
    }

    public function testPostDelete_HidesClaims(): void
    {
        $claimId = $this->saveClaim(['serial_number' => 'DEL' . uniqid()]);

        $this->assertFalse($this->postJson('/warranties/delete')['success']);
        $this->assertFalse($this->postJson('/warranties/delete', ['ids' => ['x']])['success']);
        $this->assertTrue($this->postJson('/warranties/delete', ['ids' => [(string) $claimId]])['success']);

        $this->assertNull(model(Warranty::class)->getInfo($claimId));
        $this->assertFalse($this->postClaim([], $claimId)['success']);
    }

    private function loginWithGrant(string $permissionId): int
    {
        $employeeId = $this->createEmployee(grants: [
            ['permission_id' => 'home', 'menu_group' => '--'],
            ['permission_id' => $permissionId, 'menu_group' => 'home'],
        ]);
        $this->withSession(['person_id' => $employeeId, 'menu_group' => 'home']);

        return $employeeId;
    }

    private function postClaim(array $fields, int $warrantyId = NEW_ENTRY): array
    {
        return $this->postJson("/warranties/save/{$warrantyId}", $fields + [
            'serial_number'     => 'SER' . uniqid(),
            'supplier_id'       => (string) ($this->supplierId ??= $this->createSupplier()),
            'sent_date'         => $this->formatDate('2026-02-01 09:00:00'),
            'issue_description' => 'Broken',
            'status'            => 'sent',
        ]);
    }

    private function saveClaim(array $fields, int $warrantyId = NEW_ENTRY): int
    {
        $result = $this->postClaim($fields, $warrantyId);
        $this->assertTrue($result['success'], $result['message']);

        return (int) $result['id'];
    }

    private function formatDate(string $date): string
    {
        $settings = config(OSPOS::class)->settings;

        return date($settings['dateformat'] . ' ' . $settings['timeformat'], strtotime($date));
    }

    private function createSupplier(): int
    {
        $db = Database::connect();
        $db->table('people')->insert(['first_name' => 'Sup', 'last_name' => 'Plier']);
        $personId = (int) $db->insertID();
        $db->table('suppliers')->insert(['person_id' => $personId, 'company_name' => 'Vendor ' . uniqid()]);

        return $personId;
    }

    private function createSale(string $serialNumber): int
    {
        $db = Database::connect();
        $itemId = $this->createTestItem();
        $db->table('sales')->insert(['employee_id' => 1, 'comment' => '', 'sale_status' => COMPLETED, 'sale_type' => SALE_TYPE_POS]);
        $saleId = (int) $db->insertID();
        $db->table('sales_items')->insert(['sale_id' => $saleId, 'item_id' => $itemId, 'line' => 1, 'serialnumber' => $serialNumber, 'quantity_purchased' => 1, 'item_cost_price' => 1, 'item_unit_price' => 1, 'item_location' => 1]);

        return $saleId;
    }

    private function getJson(string $uri, array $query = []): array
    {
        return json_decode((string) $this->get($uri, $query)->getJSON(), true);
    }

    private function postJson(string $uri, array $fields = []): array
    {
        return json_decode((string) $this->post($uri, $fields)->getJSON(), true);
    }
}
