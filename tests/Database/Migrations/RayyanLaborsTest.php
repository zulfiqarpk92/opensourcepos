<?php

declare(strict_types=1);

namespace Tests\Database\Migrations;

use App\Database\Migrations\RayyanLabors;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use RuntimeException;
use Tests\Support\DatabaseBootstrapTrait;

final class RayyanLaborsTest extends CIUnitTestCase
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

        helper('migration');
    }

    protected function tearDown(): void
    {
        (new RayyanLabors())->down();
        (new RayyanLabors())->up();

        parent::tearDown();
    }

    public function testUp_CreatesTablesAndRegistersModuleOnFreshInstall(): void
    {
        $this->assertCorrectTables();
        $this->assertSame([1, 1, 1], $this->registrations());
        $this->assertSame('1', (string) $this->db->table('grants')->where('permission_id', 'labors')->get()->getRow()->person_id);
    }

    public function testUp_CorrectsForkTables(): void
    {
        $this->createForkTables();
        $this->db->query("INSERT INTO {$this->db->prefixTable('labors')} (person_id, employee_id) VALUES (7, 1)");
        $this->db->query("INSERT INTO {$this->db->prefixTable('labors_payments')} (labor_id, amount, payment_date) VALUES (7, 1000, '2021-02-03 04:05:06'), (7, 500, '0000-00-00 00:00:00')");

        (new RayyanLabors())->up();

        $this->assertCorrectTables();
        $payments = $this->db->table('labors_payments')->orderBy('payment_id')->get()->getResultArray();
        $this->assertSame(['1000.00', '500.00'], array_column($payments, 'amount'));
        $this->assertSame('2021-02-03 04:05:06', $payments[0]['payment_date']);
        $this->assertStringStartsNotWith('0000', $payments[1]['payment_date']);
        $this->assertSame(1, $this->db->table('labors')->countAllResults());
    }

    public function testUp_AddsMissingGrantAndIsRepeatable(): void
    {
        $this->db->table('grants')->where('permission_id', 'labors')->delete();

        (new RayyanLabors())->up();
        (new RayyanLabors())->up();

        $this->assertSame([1, 1, 1], $this->registrations());
        $this->assertCorrectTables();
    }

    public function testUp_RejectsDuplicateLabors(): void
    {
        $this->createForkTables();
        $this->db->query("INSERT INTO {$this->db->prefixTable('labors')} (person_id, employee_id) VALUES (7, 1), (7, 1)");

        $this->expectException(RuntimeException::class);

        (new RayyanLabors())->up();
    }

    public function testDown_RemovesTablesAndRegistration(): void
    {
        (new RayyanLabors())->down();
        $this->db->resetDataCache();

        $this->assertFalse($this->db->tableExists('labors'));
        $this->assertFalse($this->db->tableExists('labors_payments'));
        $this->assertSame([0, 0, 0], $this->registrations());
    }

    private function createForkTables(): void
    {
        $labors = $this->db->prefixTable('labors');
        $payments = $this->db->prefixTable('labors_payments');
        $this->db->query("DROP TABLE {$labors}, {$payments}");
        $this->db->query("CREATE TABLE {$labors} (
            person_id INT(10) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            employee_id INT(10) NOT NULL,
            deleted TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
            KEY person_id (person_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8");
        $this->db->query("CREATE TABLE {$payments} (
            payment_id INT(10) UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            labor_id INT(11) NOT NULL DEFAULT 0,
            credit TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
            amount DOUBLE(22,0) NOT NULL,
            payment_date TIMESTAMP NOT NULL DEFAULT '0000-00-00 00:00:00',
            reference VARCHAR(32) NULL,
            comments MEDIUMTEXT NULL,
            KEY labor_id (labor_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8");
        $this->db->resetDataCache();
    }

    private function assertCorrectTables(): void
    {
        $this->db->resetDataCache();
        $types = array_column($this->db->getFieldData('labors_payments'), 'type', 'name');
        $this->assertSame(['decimal', 'datetime'], [$types['amount'], $types['payment_date']]);
        $this->assertTrue(primaryKeyExists('labors'));
        $this->assertFalse(indexExists('labors', 'person_id'));
        $this->assertTrue(indexExists('labors_payments', 'labor_id'));

        foreach (['labors', 'labors_payments'] as $table) {
            $status = $this->db->query('SHOW TABLE STATUS WHERE Name = ?', [$this->db->prefixTable($table)])->getRow();
            $this->assertSame('utf8mb4_unicode_520_ci', $status->Collation);
        }
    }

    private function registrations(): array
    {
        return [
            $this->db->table('modules')->where('module_id', 'labors')->countAllResults(),
            $this->db->table('permissions')->where('permission_id', 'labors')->countAllResults(),
            $this->db->table('grants')->where('permission_id', 'labors')->countAllResults(),
        ];
    }
}
