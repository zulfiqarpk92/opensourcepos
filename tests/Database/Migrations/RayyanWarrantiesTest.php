<?php

declare(strict_types=1);

namespace Tests\Database\Migrations;

use App\Database\Migrations\RayyanWarranties;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Tests\Support\DatabaseBootstrapTrait;

final class RayyanWarrantiesTest extends CIUnitTestCase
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
    }

    protected function tearDown(): void
    {
        (new RayyanWarranties())->down();
        (new RayyanWarranties())->up();

        parent::tearDown();
    }

    public function testUp_CreatesTableAndRegistersModuleOnFreshInstall(): void
    {
        $this->assertCorrectTable();
        $this->assertSame([1, 1, 1], $this->registrations());
    }

    public function testUp_CorrectsForkTableAndKeepsRows(): void
    {
        $table = $this->db->prefixTable('warranties');
        $this->db->query("ALTER TABLE {$table} CONVERT TO CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci");
        $this->db->query("INSERT INTO {$table} (serial_number, sent_date, issue_description, employee_id) VALUES ('KEEP', '2026-09-02 10:00:00', 'No picture', 1)");

        (new RayyanWarranties())->up();

        $this->assertCorrectTable();
        $row = $this->db->table('warranties')->where('serial_number', 'KEEP')->get()->getRow();
        $this->assertSame(['No picture', '2026-09-02 10:00:00', 'sent', '0.00'], [$row->issue_description, $row->sent_date, $row->status, $row->additional_cost]);
    }

    public function testUp_KeepsRevokedGrantWhenModuleExists(): void
    {
        $this->db->table('grants')->where('permission_id', 'warranties')->delete();

        (new RayyanWarranties())->up();

        $this->assertSame([1, 1, 0], $this->registrations());
    }

    public function testDown_RemovesTableAndRegistration(): void
    {
        (new RayyanWarranties())->down();
        $this->db->resetDataCache();

        $this->assertFalse($this->db->tableExists('warranties'));
        $this->assertSame([0, 0, 0], $this->registrations());
    }

    private function assertCorrectTable(): void
    {
        $status = $this->db->query('SHOW TABLE STATUS WHERE Name = ?', [$this->db->prefixTable('warranties')])->getRow();
        $this->assertSame('utf8mb4_unicode_520_ci', $status->Collation);
        $types = array_column($this->db->getFieldData('warranties'), 'type', 'name');
        $this->assertSame(['text', 'text', 'decimal'], [$types['issue_description'], $types['resolution_notes'], $types['additional_cost']]);
    }

    private function registrations(): array
    {
        return [
            $this->db->table('modules')->where('module_id', 'warranties')->countAllResults(),
            $this->db->table('permissions')->where('permission_id', 'warranties')->countAllResults(),
            $this->db->table('grants')->where('permission_id', 'warranties')->countAllResults(),
        ];
    }
}
