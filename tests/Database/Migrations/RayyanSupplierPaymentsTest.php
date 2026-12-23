<?php

declare(strict_types=1);

namespace Tests\Database\Migrations;

use App\Database\Migrations\RayyanSupplierPayments;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Tests\Support\DatabaseBootstrapTrait;

final class RayyanSupplierPaymentsTest extends CIUnitTestCase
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
        (new RayyanSupplierPayments())->up();
        $this->db->resetDataCache();

        parent::tearDown();
    }

    public function testUp_CreatesCorrectedTableOnFreshInstall(): void
    {
        $this->assertTrue($this->db->tableExists('suppliers_payments'));

        $fields = $this->fieldMap();
        $this->assertSame('decimal', strtolower((string) $fields['amount_tendered']->type));
        $this->assertSame('datetime', strtolower((string) $fields['payment_date']->type));
        $this->assertStringNotContainsString('on update', strtolower($this->createSql()));
        $this->assertTrue($this->indexExists('supplier_id') || $this->indexExists('person_id'));
        $this->assertTrue($this->indexExists('receiving_id'));
        $this->assertStringContainsString('utf8mb4', strtolower($this->createSql()));
    }

    public function testUp_CorrectsForkShapedTable(): void
    {
        $table = $this->db->prefixTable('suppliers_payments');
        $this->db->query("DROP TABLE IF EXISTS {$table}");
        $this->db->query("
            CREATE TABLE {$table} (
              supplier_payment_id int(10) unsigned NOT NULL AUTO_INCREMENT,
              supplier_id int(11) NOT NULL DEFAULT 0,
              receiving_id int(11) NOT NULL DEFAULT 0,
              amount_tendered double NOT NULL,
              payment_date timestamp NOT NULL DEFAULT '0000-00-00 00:00:00' ON UPDATE current_timestamp(),
              reference varchar(32) DEFAULT NULL,
              comments text DEFAULT NULL,
              PRIMARY KEY (supplier_payment_id),
              KEY person_id (supplier_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8
        ");
        $this->db->query("
            INSERT INTO {$table} (supplier_id, receiving_id, amount_tendered, payment_date, reference, comments)
            VALUES (7, 3, 12.5, '0000-00-00 00:00:00', 'OLD', 'zero date')
        ");
        $this->db->resetDataCache();

        (new RayyanSupplierPayments())->up();
        $this->db->resetDataCache();

        $fields = $this->fieldMap();
        $this->assertSame('decimal', strtolower((string) $fields['amount_tendered']->type));
        $this->assertSame('datetime', strtolower((string) $fields['payment_date']->type));
        $this->assertStringNotContainsString('on update', strtolower($this->createSql()));
        $this->assertTrue($this->indexExists('receiving_id'));
        $this->assertStringContainsString('utf8mb4', strtolower($this->createSql()));

        $row = $this->db->table('suppliers_payments')->where('supplier_id', 7)->get()->getRowArray();
        $this->assertSame('12.50', $row['amount_tendered']);
        $this->assertNotSame('0000-00-00 00:00:00', $row['payment_date']);
        $this->assertNotEmpty($row['payment_date']);
        $this->assertSame('OLD', $row['reference']);
    }

    /**
     * @return array<string, object>
     */
    private function fieldMap(): array
    {
        $fields = [];

        foreach ($this->db->getFieldData('suppliers_payments') as $field) {
            $fields[$field->name] = $field;
        }

        return $fields;
    }

    private function createSql(): string
    {
        $table = $this->db->prefixTable('suppliers_payments');
        $row   = $this->db->query("SHOW CREATE TABLE {$table}")->getRowArray();

        return (string) ($row['Create Table'] ?? '');
    }

    private function indexExists(string $index): bool
    {
        $table  = $this->db->prefixTable('suppliers_payments');
        $result = $this->db->query(
            'SELECT COUNT(*) AS count FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?',
            [$table, $index],
        )->getRowArray();

        return (int) ($result['count'] ?? 0) > 0;
    }
}
