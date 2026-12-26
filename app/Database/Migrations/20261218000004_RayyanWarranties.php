<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class RayyanWarranties extends Migration
{
    public function up(): void
    {
        $this->createTable();
        $this->registerModule();
    }

    public function down(): void
    {
        foreach (['grants' => 'permission_id', 'permissions' => 'permission_id', 'modules' => 'module_id'] as $table => $column) {
            $this->db->table($table)->where($column, 'warranties')->delete();
        }

        $this->forge->dropTable('warranties', true);
    }

    private function createTable(): void
    {
        $table = $this->db->prefixTable('warranties');

        $this->db->query("CREATE TABLE IF NOT EXISTS {$table} (
            warranty_id INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
            serial_number VARCHAR(64) NOT NULL,
            item_id INT(10) NULL,
            item_name VARCHAR(255) NULL,
            customer_id INT(10) NULL,
            sale_id INT(10) NULL,
            supplier_id INT(10) NULL,
            sent_date DATETIME NOT NULL,
            received_date DATETIME NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'sent',
            issue_description TEXT NULL,
            claim_reference VARCHAR(64) NULL,
            resolution_notes TEXT NULL,
            additional_cost DECIMAL(15,2) NOT NULL DEFAULT 0,
            employee_id INT(10) NOT NULL,
            received_employee_id INT(10) NULL,
            deleted TINYINT(1) NOT NULL DEFAULT 0,
            PRIMARY KEY (warranty_id),
            KEY serial_number (serial_number),
            KEY status (status),
            KEY supplier_id (supplier_id),
            KEY sent_date (sent_date),
            KEY deleted (deleted)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci");
        $this->db->query("ALTER TABLE {$table} CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci");
        // The conversion widens TEXT to MEDIUMTEXT
        $this->db->query("ALTER TABLE {$table} MODIFY issue_description TEXT NULL, MODIFY resolution_notes TEXT NULL");
        $this->db->resetDataCache();
    }

    private function registerModule(): void
    {
        $isRegistered = $this->db->table('modules')->where('module_id', 'warranties')->countAllResults() > 0;

        $this->db->table('modules')->ignore(true)->insert([
            'name_lang_key' => 'module_warranties',
            'desc_lang_key' => 'module_warranties_desc',
            'sort'          => 42,
            'module_id'     => 'warranties',
        ]);
        $this->db->table('permissions')->ignore(true)->insert(['permission_id' => 'warranties', 'module_id' => 'warranties']);

        // Grants of an existing module may have been changed by hand
        if ($isRegistered) {
            return;
        }

        foreach ($this->db->table('employees')->select('person_id')->where('deleted', 0)->get()->getResult() as $employee) {
            $this->db->table('grants')->ignore(true)->insert(['permission_id' => 'warranties', 'person_id' => $employee->person_id, 'menu_group' => 'home']);
        }
    }
}
