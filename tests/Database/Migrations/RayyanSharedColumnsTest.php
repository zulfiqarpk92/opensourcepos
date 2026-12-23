<?php

declare(strict_types=1);

namespace Tests\Database\Migrations;

use App\Database\Migrations\RayyanSharedColumns;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Tests\Support\DatabaseBootstrapTrait;

final class RayyanSharedColumnsTest extends CIUnitTestCase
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
        (new RayyanSharedColumns())->up();
        $this->db->resetDataCache();

        parent::tearDown();
    }

    public function testUp_AddsSharedColumnsAndConfigKeys(): void
    {
        $this->assertTrue($this->db->fieldExists('wsale_price', 'items'));
        $this->assertTrue($this->db->fieldExists('percentage', 'items'));
        $this->assertTrue($this->db->fieldExists('extra_percentage', 'items'));
        $this->assertTrue($this->db->fieldExists('bonus', 'items'));
        $this->assertTrue($this->db->fieldExists('init_balance', 'customers'));
        $this->assertTrue($this->db->fieldExists('init_balance', 'suppliers'));
        $this->assertTrue($this->db->fieldExists('is_monthly', 'expenses'));
        $this->assertTrue($this->db->fieldExists('source', 'inventory'));
        $this->assertTrue($this->db->fieldExists('source_id', 'inventory'));

        $this->assertSame('decimal', strtolower((string) $this->fieldType('items', 'wsale_price')));
        $this->assertSame('decimal', strtolower((string) $this->fieldType('customers', 'init_balance')));
        $this->assertSame('decimal', strtolower((string) $this->fieldType('suppliers', 'init_balance')));

        $this->assertFalse($this->db->fieldExists('active', 'modules'));
        $this->assertSame('tinyint', strtolower((string) $this->fieldType('suppliers', 'category')));

        foreach (['medical_pricing', 'lab_category', 'xray_category', 'receiving_calculate_new_price'] as $key) {
            $this->assertNotNull($this->db->table('app_config')->where('key', $key)->get()->getRowArray());
        }

        $this->db->table('app_config')->where('key', 'medical_pricing')->delete();
        (new RayyanSharedColumns())->up();
        $inserted = $this->db->table('app_config')->where('key', 'medical_pricing')->get()->getRowArray();
        $this->assertSame('0', (string) ($inserted['value'] ?? ''));
    }

    public function testUp_ConvertsExistingDoubleInitBalanceAndKeepsConfigValues(): void
    {
        $customers = $this->db->prefixTable('customers');
        $suppliers = $this->db->prefixTable('suppliers');
        $this->db->query("ALTER TABLE {$customers} MODIFY init_balance DOUBLE NOT NULL DEFAULT 0");
        $this->db->query("ALTER TABLE {$suppliers} MODIFY init_balance DOUBLE NOT NULL DEFAULT 0");
        $this->db->table('app_config')->where('key', 'receiving_calculate_new_price')->update(['value' => '1']);
        $this->db->resetDataCache();

        (new RayyanSharedColumns())->up();
        $this->db->resetDataCache();

        $this->assertSame('decimal', strtolower((string) $this->fieldType('customers', 'init_balance')));
        $this->assertSame('decimal', strtolower((string) $this->fieldType('suppliers', 'init_balance')));

        $row = $this->db->table('app_config')->where('key', 'receiving_calculate_new_price')->get()->getRowArray();
        $this->assertSame('1', (string) ($row['value'] ?? ''));
    }

    public function testDown_DropsAddedColumnsAndKeys(): void
    {
        (new RayyanSharedColumns())->down();
        $this->db->resetDataCache();

        $this->assertFalse($this->db->fieldExists('wsale_price', 'items'));
        $this->assertFalse($this->db->fieldExists('init_balance', 'customers'));
        $this->assertFalse($this->db->fieldExists('is_monthly', 'expenses'));
        $this->assertNull($this->db->table('app_config')->where('key', 'medical_pricing')->get()->getRowArray());
        $this->assertTrue($this->db->fieldExists('category', 'suppliers'));
    }

    private function fieldType(string $table, string $fieldName): string
    {
        foreach ($this->db->getFieldData($table) as $field) {
            if ($field->name === $fieldName) {
                return (string) $field->type;
            }
        }

        return '';
    }
}
