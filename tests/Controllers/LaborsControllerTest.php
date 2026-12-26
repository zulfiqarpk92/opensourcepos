<?php

declare(strict_types=1);

namespace Tests\Controllers;

use App\Models\Labor;
use App\Models\Labor_payment;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\OSPOS;
use Config\Services;
use Tests\Support\DatabaseBootstrapTrait;
use Tests\Support\EmployeeFixtureTrait;

/**
 * @internal
 */
final class LaborsControllerTest extends CIUnitTestCase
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
    private int $employeeId;

    protected function setUp(): void
    {
        $this->resetDatabaseOnce();

        parent::setUp();

        config(OSPOS::class)->update_settings();
        $this->employeeId = $this->loginWithGrant('labors');
    }

    public function testGetIndex_RequiresGrant(): void
    {
        $this->get('/labors')->assertStatus(200);
        $home = $this->get('/home');
        $home->assertStatus(200);
        $this->assertStringContainsString('labors.svg', $home->getBody());

        // View data stays in the shared renderer between two test requests
        Services::resetSingle('renderer');
        $this->loginWithGrant('customers');
        $home = $this->get('/home');
        $home->assertStatus(200);
        $this->assertStringContainsString('customers.svg', $home->getBody());
        $this->assertStringNotContainsString('labors.svg', $home->getBody());
        $this->assertStringContainsString('no_access/labors', $this->get('/labors')->getRedirectUrl());
    }

    public function testGetSearch_ReturnsBalance(): void
    {
        $name    = 'Balance' . uniqid();
        $laborId = $this->createLabor($name);
        $this->addPayment($laborId, 1, '100.50');
        $this->addPayment($laborId, 0, '130.75');
        $this->createLabor($name);

        $result = $this->getJson('/labors/search', ['search' => $name, 'limit' => '25', 'offset' => '0', 'sort' => 'balance', 'order' => 'asc']);

        $this->assertSame(2, $result['total']);
        $this->assertSame([to_currency('100.50'), to_currency('130.75'), to_currency('-30.25')], [$result['rows'][0]['total'], $result['rows'][0]['paid'], $result['rows'][0]['balance']]);
        $this->assertSame(to_currency('0'), $result['rows'][1]['balance']);
        $this->assertSame(to_currency('-30.25'), $this->getJson("/labors/row/{$laborId}")['balance']);
        $this->get('/labors/row/999999')->assertStatus(404);
    }

    public function testPostSave_UsesSessionEmployeeAndKeepsCreatorOnUpdate(): void
    {
        $result = $this->postJson('/labors/save', ['first_name' => 'tile fixer', 'employee_id' => '1', 'date' => 'x', 'created_at' => '2000-01-01']);

        $this->assertTrue($result['success']);
        $created = model(Labor::class)->getInfo((int) $result['id']);
        $this->assertSame(['Tile Fixer', (string) $this->employeeId], [$created->first_name, (string) $created->employee_id]);
        $this->assertStringStartsNotWith('2000', $created->created_at);

        $this->loginWithGrant('labors');
        $this->assertTrue($this->postJson("/labors/save/{$result['id']}", ['first_name' => "O'Brien", 'city' => 'Lahore', 'comments' => 'Tiles & paint'])['success']);
        $updated = model(Labor::class)->getInfo((int) $result['id']);
        $this->assertSame(["O'Brien", 'Tiles & paint'], [$updated->first_name, $updated->comments]);
        $this->assertGreaterThan(0, $this->getJson('/labors/search', ['search' => "O'Brien"])['total']);
        $this->assertSame([$created->created_at, (string) $this->employeeId, 'Lahore'], [$updated->created_at, (string) $updated->employee_id, $updated->city]);
    }

    public function testPostSave_RejectsInvalidLabors(): void
    {
        $email = model(Labor::class)->getInfo($this->createLabor('First'))->email;

        $this->assertFalse($this->postJson('/labors/save', ['first_name' => ' '])['success']);
        $this->assertFalse($this->postJson('/labors/save', ['first_name' => 'Copy', 'email' => $email])['success']);
        $this->assertFalse($this->postJson('/labors/save/1', ['first_name' => 'Admin'])['success']);
        $this->assertSame('false', trim((string) $this->post('/labors/checkEmail', ['email' => $email, 'person_id' => ''])->getJSON(), '"'));
    }

    public function testGetView_ShowsLedger(): void
    {
        $laborId = $this->createLabor('Ledger');
        $this->addPayment($laborId, 1, '40.00', '<b>x</b>');
        $this->addPayment($laborId, 0, '15.00');

        $body = $this->get("/labors/view/{$laborId}")->getBody();

        $this->assertStringContainsString(trim(json_encode(to_currency('25.00')), '"'), $body);
        $this->assertStringNotContainsString('<b>x</b>', $body);
        $this->assertStringNotContainsString('labor_balance"', $this->get('/labors/view')->getBody());
    }

    public function testPostAddPayment_SavesCreditAndDebit(): void
    {
        $laborId = $this->createLabor('Paid');

        $this->assertTrue($this->savePayment($laborId, ['amount_tendered' => '12.345', 'credit' => '1', 'reference' => 'REF', 'comments' => "It's"])['success']);
        $this->assertTrue($this->savePayment($laborId, ['amount_tendered' => '5'])['success']);

        $payments = model(Labor_payment::class)->getByLabor($laborId);
        $this->assertSame([['1', '12.35'], ['0', '5.00']], array_map(static fn (array $payment): array => [(string) $payment['credit'], $payment['amount']], $payments));
        $this->assertSame(['REF', "It's", '2026-01-20 08:30:00'], [$payments[0]['reference'], $payments[0]['comments'], $payments[0]['payment_date']]);
    }

    public function testPostAddPayment_RejectsInvalidPayments(): void
    {
        $laborId   = $this->createLabor('Invalid');
        $deletedId = $this->createLabor('Deleted');
        model(Labor::class)->delete($deletedId);

        foreach (['0', '-5', 'abc', '0.001'] as $amount) {
            $this->assertFalse($this->savePayment($laborId, ['amount_tendered' => $amount])['success']);
        }

        $this->assertFalse($this->savePayment($laborId, ['payment_date' => 'tomorrow'])['success']);
        $this->assertFalse($this->savePayment($laborId, ['reference' => str_repeat('x', 33)])['success']);

        foreach ([1, 999999, NEW_ENTRY, $deletedId] as $unknownId) {
            $this->assertFalse($this->savePayment($unknownId, [])['success']);
            $this->assertSame([], model(Labor_payment::class)->getByLabor($unknownId));
        }

        $this->assertSame([], model(Labor_payment::class)->getByLabor($laborId));
    }

    public function testPostRemovePayment_ReturnsUpdatedBalance(): void
    {
        $laborId   = $this->createLabor('Remove');
        $removedId = $this->addPayment($laborId, 1, '40.00');
        $this->addPayment($laborId, 0, '15.00');

        $result = $this->postJson("/labors/removePayment/{$removedId}");

        $this->assertTrue($result['success']);
        $this->assertSame(to_currency('-15.00'), $result['balance']);
        $this->assertCount(2, $result['payments']);
        $this->assertFalse($this->postJson("/labors/removePayment/{$removedId}")['success']);
    }

    public function testPostRemovePayment_RequiresPost(): void
    {
        $paymentId = $this->addPayment($this->createLabor('Get'), 1, '1.00');

        try {
            $this->assertNotSame(200, $this->get("/labors/removePayment/{$paymentId}")->response()->getStatusCode());
        } catch (PageNotFoundException) {
        }

        $this->assertNotNull(model(Labor_payment::class)->getPayment($paymentId));
    }

    public function testPostDelete_DeletesSelectedLabors(): void
    {
        $name    = 'Delete' . uniqid();
        $laborId = $this->createLabor($name);

        $this->assertFalse($this->postJson('/labors/delete')['success']);
        $this->assertTrue($this->postJson('/labors/delete', ['ids' => [(string) $laborId]])['success']);

        $this->assertSame('1', (string) model(Labor::class)->getInfo($laborId)->deleted);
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

    private function createLabor(string $firstName): int
    {
        $personData = ['first_name' => $firstName, 'email' => uniqid() . '@test.com'];
        $laborData  = ['created_at' => '2026-01-02 03:04:05', 'employee_id' => 1];
        $this->assertTrue(model(Labor::class)->saveLabor($personData, $laborData));

        return (int) $laborData['person_id'];
    }

    private function addPayment(int $laborId, int $credit, string $amount, string $comments = ''): int
    {
        return (int) model(Labor_payment::class)->insertPayment(['labor_id' => $laborId, 'credit' => $credit, 'amount' => $amount, 'payment_date' => '2026-01-05 00:00:00', 'comments' => $comments]);
    }

    private function savePayment(int $laborId, array $fields): array
    {
        $settings = config(OSPOS::class)->settings;
        $date     = date($settings['dateformat'] . ' ' . $settings['timeformat'], strtotime('2026-01-20 08:30:00'));

        return $this->postJson("/labors/addPayment/{$laborId}", $fields + ['amount_tendered' => '1', 'payment_date' => $date, 'reference' => '', 'comments' => '']);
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
