<?php

declare(strict_types=1);

namespace Tests\Models;

use App\Models\Employee;
use App\Models\Labor;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\OSPOS;
use Tests\Support\DatabaseBootstrapTrait;

final class LaborTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use DatabaseBootstrapTrait;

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

    public function testSaveLabor_InsertsThenUpdatesPerson(): void
    {
        $laborId = $this->createLabor('Painter');
        $personData = ['first_name' => 'Plumber'];
        $laborData = [];

        $this->assertTrue(model(Labor::class)->saveLabor($personData, $laborData, $laborId));

        $labor = model(Labor::class)->getInfo($laborId);
        $this->assertSame(['Plumber', '2026-01-02 03:04:05', '1'], [$labor->first_name, $labor->created_at, (string) $labor->employee_id]);
    }

    public function testSaveLabor_RejectsPersonWhoIsNotLabor(): void
    {
        $personData = ['first_name' => 'Overwritten'];
        $laborData = [];

        $this->assertFalse(model(Labor::class)->saveLabor($personData, $laborData, 1));

        $this->assertNotSame('Overwritten', model(Employee::class)->getInfo(1)->first_name);
        $this->assertFalse(model(Labor::class)->exists(1));
    }

    public function testGetInfo_ReturnsEmptyObjectForUnknownId(): void
    {
        $labor = model(Labor::class)->getInfo(999999);

        $this->assertSame(['', '', ''], [$labor->person_id, $labor->created_at, (string) $labor->first_name]);
    }

    public function testSearch_FindsNamesAndContactsButNotDeleted(): void
    {
        $name = 'Mason' . uniqid();
        $ids = [$this->createLabor($name, 'Alpha', '0300111'), $this->createLabor($name, 'Beta')];
        $deletedId = $this->createLabor($name, 'Gone');
        $model = model(Labor::class);
        $this->assertTrue($model->delete_list([$deletedId]));

        $this->assertSame(2, $model->get_found_rows($name));
        $this->assertSame(array_reverse($ids), array_map('intval', array_column($model->search($name, 25, 0, 'last_name', 'desc')->getResultArray(), 'person_id')));
        $this->assertCount(1, $model->search($name, 1)->getResult());
        $this->assertSame([['value' => (string) $ids[0], 'label' => "{$name} Alpha [0300111]"]], $model->get_search_suggestions("{$name} Alpha"));
    }

    public function testDelete_ScramblesPersonWhenPrivacyIsEnforced(): void
    {
        $settings = &config(OSPOS::class)->settings;
        $settings['enforce_privacy'] = '0';
        $keptId = $this->createLabor('Kept');
        $this->assertTrue(model(Labor::class)->delete($keptId));
        $settings['enforce_privacy'] = '1';
        $scrambledId = $this->createLabor('Secret');
        $this->assertTrue(model(Labor::class)->delete($scrambledId));
        model(Labor::class)->delete(1);

        $kept = model(Labor::class)->getInfo($keptId);
        $scrambled = model(Labor::class)->getInfo($scrambledId);
        $this->assertSame(['Kept', '1'], [$kept->first_name, (string) $kept->deleted]);
        $this->assertSame([(string) $scrambledId, '1'], [$scrambled->first_name, (string) $scrambled->deleted]);
        $this->assertNotSame('1', model(Employee::class)->getInfo(1)->first_name);
    }

    public function testCheckEmailExists_IgnoresOwnAndDeletedRecords(): void
    {
        $laborId = $this->createLabor('Mail');
        $email = model(Labor::class)->getInfo($laborId)->email;

        $this->assertTrue(model(Labor::class)->check_email_exists($email));
        $this->assertFalse(model(Labor::class)->check_email_exists($email, (string) $laborId));
        $this->assertFalse(model(Labor::class)->check_email_exists(''));
        model(Labor::class)->delete($laborId);
        $this->assertFalse(model(Labor::class)->check_email_exists($email));
    }

    private function createLabor(string $firstName, string $lastName = '', string $phone = ''): int
    {
        $personData = ['first_name' => $firstName, 'last_name' => $lastName, 'phone_number' => $phone, 'email' => uniqid() . '@test.com'];
        $laborData = ['created_at' => '2026-01-02 03:04:05', 'employee_id' => 1];
        $this->assertTrue(model(Labor::class)->saveLabor($personData, $laborData));

        return (int) $laborData['person_id'];
    }
}
