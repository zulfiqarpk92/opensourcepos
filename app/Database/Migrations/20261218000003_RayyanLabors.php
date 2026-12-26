<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

class RayyanLabors extends Migration
{
    public function up(): void
    {
        helper('migration');

        $this->createTables();
        $this->correctTables();
        $this->registerModule();
    }

    public function down(): void
    {
        foreach (['grants' => 'permission_id', 'permissions' => 'permission_id', 'modules' => 'module_id'] as $table => $column) {
            $this->db->table($table)->where($column, 'labors')->delete();
        }

        $this->forge->dropTable('labors_payments', true);
        $this->forge->dropTable('labors', true);
    }

    private function createTables(): void
    {
        $labors = $this->db->prefixTable('labors');
        $payments = $this->db->prefixTable('labors_payments');

        $this->db->query("CREATE TABLE IF NOT EXISTS {$labors} (
            person_id INT(10) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            employee_id INT(10) NOT NULL,
            deleted TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (person_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci");
        $this->db->query("CREATE TABLE IF NOT EXISTS {$payments} (
            payment_id INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
            labor_id INT(11) NOT NULL DEFAULT 0,
            credit TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
            amount DECIMAL(15,2) NOT NULL DEFAULT 0,
            payment_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            reference VARCHAR(32) NULL,
            comments MEDIUMTEXT NULL,
            PRIMARY KEY (payment_id),
            KEY labor_id (labor_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci");
        $this->db->resetDataCache();
    }

    private function correctTables(): void
    {
        $labors = $this->db->prefixTable('labors');
        $payments = $this->db->prefixTable('labors_payments');

        if (!primaryKeyExists('labors')) {
            $duplicate = $this->db->table('labors')->select('person_id')->groupBy('person_id')->having('COUNT(*) >', 1)->get()->getRow();

            if ($duplicate !== null) {
                throw new RuntimeException("Labor {$duplicate->person_id} exists more than once. Remove the duplicate rows and run the migration again.");
            }

            $this->db->query("ALTER TABLE {$labors} ADD PRIMARY KEY (person_id)");
        }

        if (indexExists('labors', 'person_id')) {
            $this->db->query("ALTER TABLE {$labors} DROP INDEX person_id");
        }

        $this->db->query("UPDATE {$payments} SET payment_date = CURRENT_TIMESTAMP WHERE CAST(payment_date AS CHAR) LIKE '0000-00-00%'");
        $this->db->query("ALTER TABLE {$payments} MODIFY payment_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, MODIFY amount DECIMAL(15,2) NOT NULL DEFAULT 0");

        if (!indexExists('labors_payments', 'labor_id')) {
            $this->db->query("ALTER TABLE {$payments} ADD KEY labor_id (labor_id)");
        }

        foreach ([$labors, $payments] as $table) {
            $this->db->query("ALTER TABLE {$table} CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci");
        }

        $this->db->resetDataCache();
    }

    private function registerModule(): void
    {
        $this->db->table('modules')->ignore(true)->insert([
            'name_lang_key' => 'module_labors',
            'desc_lang_key' => 'module_labors_desc',
            'sort'          => 41,
            'module_id'     => 'labors',
        ]);
        $this->db->table('permissions')->ignore(true)->insert(['permission_id' => 'labors', 'module_id' => 'labors']);

        if ($this->db->table('employees')->where('person_id', 1)->countAllResults() > 0) {
            $this->db->table('grants')->ignore(true)->insert(['permission_id' => 'labors', 'person_id' => 1, 'menu_group' => 'home']);
        }
    }
}
