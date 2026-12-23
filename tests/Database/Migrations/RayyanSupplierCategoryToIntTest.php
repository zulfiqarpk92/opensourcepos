<?php

declare(strict_types=1);

namespace Tests\Database\Migrations;

use App\Database\Migrations\RayyanSupplierCategoryToInt;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Tests\Support\DatabaseBootstrapTrait;

final class RayyanSupplierCategoryToIntTest extends CIUnitTestCase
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

    public function testUp_MapsTextCategoriesToInts(): void
    {
        $this->db->table('app_config')->replace(['key' => 'lab_category', 'value' => 'Lab Work']);
        $this->db->table('app_config')->replace(['key' => 'xray_category', 'value' => 'X-Ray Work']);

        $this->makeCategoryVarchar();

        $ids = [
            'zero'    => $this->insertSupplier('0'),
            'empty'   => $this->insertSupplier(''),
            'store'   => $this->insertSupplier('Store'),
            'one'     => $this->insertSupplier('1'),
            'lab'     => $this->insertSupplier('Lab Work'),
            'xray'    => $this->insertSupplier('X-Ray Work'),
            'unknown' => $this->insertSupplier('Mystery'),
        ];

        (new RayyanSupplierCategoryToInt())->up();

        $this->assertSame(0, $this->categoryOf($ids['zero']));
        $this->assertSame(0, $this->categoryOf($ids['empty']));
        $this->assertSame(0, $this->categoryOf($ids['store']));
        $this->assertSame(1, $this->categoryOf($ids['one']));
        $this->assertSame(2, $this->categoryOf($ids['lab']));
        $this->assertSame(3, $this->categoryOf($ids['xray']));
        $this->assertSame(0, $this->categoryOf($ids['unknown']));
    }

    public function testUp_IsNoOpOnFreshInstall(): void
    {
        $supplierId = $this->insertSupplier('1');
        $before     = $this->categoryOf($supplierId);

        (new RayyanSupplierCategoryToInt())->up();

        $this->assertSame($before, $this->categoryOf($supplierId));
        $this->assertSame(1, $this->categoryOf($supplierId));
    }

    private function makeCategoryVarchar(): void
    {
        $table = $this->db->prefixTable('suppliers');
        $this->db->query("ALTER TABLE {$table} MODIFY category VARCHAR(50) NOT NULL");
        $this->db->resetDataCache();
    }

    private function insertSupplier(string $category): int
    {
        $this->db->table('people')->insert([
            'first_name'   => 'Cat',
            'last_name'    => 'Supplier',
            'phone_number' => '',
            'email'        => '',
        ]);
        $personId = (int) $this->db->insertID();

        $this->db->table('suppliers')->insert([
            'person_id'      => $personId,
            'company_name'   => 'Cat Co ' . $personId,
            'account_number' => null,
            'deleted'        => 0,
            'category'       => $category,
        ]);

        return $personId;
    }

    private function categoryOf(int $personId): int
    {
        $row = $this->db->table('suppliers')->where('person_id', $personId)->get()->getRowArray();

        return (int) ($row['category'] ?? -1);
    }
}
