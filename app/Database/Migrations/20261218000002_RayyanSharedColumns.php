<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class RayyanSharedColumns extends Migration
{
    public function up(): void
    {
        $this->addColumnIfMissing('items', 'wsale_price', 'DECIMAL(15,2) NOT NULL DEFAULT 0');
        $this->addColumnIfMissing('items', 'percentage', 'FLOAT UNSIGNED ZEROFILL NOT NULL DEFAULT 0');
        $this->addColumnIfMissing('items', 'extra_percentage', 'FLOAT UNSIGNED NOT NULL DEFAULT 0');
        $this->addColumnIfMissing('items', 'bonus', "VARCHAR(10) NOT NULL DEFAULT '1-0'");
        $this->addColumnIfMissing('customers', 'init_balance', 'DECIMAL(15,2) NOT NULL DEFAULT 0');
        $this->addColumnIfMissing('suppliers', 'init_balance', 'DECIMAL(15,2) NOT NULL DEFAULT 0');
        $this->addColumnIfMissing('expenses', 'is_monthly', 'TINYINT UNSIGNED NOT NULL DEFAULT 0');
        $this->addColumnIfMissing('inventory', 'source', "VARCHAR(20) NOT NULL DEFAULT ''");
        $this->addColumnIfMissing('inventory', 'source_id', 'INT NOT NULL DEFAULT 0');

        $this->convertInitBalanceToDecimal('customers');
        $this->convertInitBalanceToDecimal('suppliers');

        $this->db->table('app_config')->ignore(true)->insertBatch([
            ['key' => 'medical_pricing', 'value' => '0'],
            ['key' => 'lab_category', 'value' => ''],
            ['key' => 'xray_category', 'value' => ''],
            ['key' => 'receiving_calculate_new_price', 'value' => '0'],
        ]);
    }

    public function down(): void
    {
        $this->dropColumnIfPresent('items', 'wsale_price');
        $this->dropColumnIfPresent('items', 'percentage');
        $this->dropColumnIfPresent('items', 'extra_percentage');
        $this->dropColumnIfPresent('items', 'bonus');
        $this->dropColumnIfPresent('customers', 'init_balance');
        $this->dropColumnIfPresent('suppliers', 'init_balance');
        $this->dropColumnIfPresent('expenses', 'is_monthly');
        $this->dropColumnIfPresent('inventory', 'source');
        $this->dropColumnIfPresent('inventory', 'source_id');

        $this->db->table('app_config')->whereIn('key', [
            'medical_pricing',
            'lab_category',
            'xray_category',
            'receiving_calculate_new_price',
        ])->delete();
    }

    private function addColumnIfMissing(string $table, string $column, string $definition): void
    {
        if ($this->db->fieldExists($column, $table)) {
            return;
        }

        $prefixed = $this->db->prefixTable($table);
        $this->db->query("ALTER TABLE {$prefixed} ADD COLUMN {$column} {$definition}");
        $this->db->resetDataCache();
    }

    private function dropColumnIfPresent(string $table, string $column): void
    {
        if (!$this->db->fieldExists($column, $table)) {
            return;
        }

        $this->forge->dropColumn($table, $column);
        $this->db->resetDataCache();
    }

    private function convertInitBalanceToDecimal(string $table): void
    {
        if (!$this->db->fieldExists('init_balance', $table)) {
            return;
        }

        $type = '';

        foreach ($this->db->getFieldData($table) as $field) {
            if ($field->name === 'init_balance') {
                $type = strtolower((string) $field->type);
                break;
            }
        }

        if (!in_array($type, ['double', 'float'], true)) {
            return;
        }

        $prefixed = $this->db->prefixTable($table);
        $this->db->query("ALTER TABLE {$prefixed} MODIFY init_balance DECIMAL(15,2) NOT NULL DEFAULT 0");
        $this->db->resetDataCache();
    }
}
