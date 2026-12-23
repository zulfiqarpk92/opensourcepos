<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class RayyanSupplierPayments extends Migration
{
    public function up(): void
    {
        if (!$this->db->tableExists('suppliers_payments')) {
            $this->createTable();
        }

        $this->correctTable();
    }

    public function down(): void
    {
        $this->forge->dropTable('suppliers_payments', true);
    }

    private function createTable(): void
    {
        $this->forge->addField([
            'supplier_payment_id' => [
                'type'           => 'INT',
                'constraint'     => 10,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'supplier_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => false,
                'default'    => 0,
            ],
            'receiving_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => false,
                'default'    => 0,
            ],
            'amount_tendered' => [
                'type'       => 'DECIMAL',
                'constraint' => '15,2',
                'null'       => false,
                'default'    => 0,
            ],
            'payment_date' => [
                'type' => 'DATETIME',
                'null' => false,
            ],
            'reference' => [
                'type'       => 'VARCHAR',
                'constraint' => 32,
                'null'       => true,
            ],
            'comments' => [
                'type' => 'TEXT',
                'null' => true,
            ],
        ]);
        $this->forge->addKey('supplier_payment_id', true);
        $this->forge->addKey('supplier_id');
        $this->forge->addKey('receiving_id');
        $this->forge->createTable('suppliers_payments', true, [
            'ENGINE'  => 'InnoDB',
            'CHARSET' => 'utf8mb4',
            'COLLATE' => 'utf8mb4_unicode_520_ci',
        ]);
    }

    private function correctTable(): void
    {
        $table = $this->db->prefixTable('suppliers_payments');

        $this->db->query(
            "UPDATE {$table} SET payment_date = CURRENT_TIMESTAMP WHERE payment_date IS NULL OR payment_date = '0000-00-00 00:00:00' OR CAST(payment_date AS CHAR) LIKE '0000-00-00%'",
        );
        $this->db->query("ALTER TABLE {$table} MODIFY amount_tendered DECIMAL(15,2) NOT NULL DEFAULT 0");
        $this->db->query("ALTER TABLE {$table} MODIFY payment_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP");
        $this->ensureIndex('supplier_id', 'supplier_id');
        $this->ensureIndex('receiving_id', 'receiving_id');
        $this->db->query("ALTER TABLE {$table} CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci");
        $this->db->resetDataCache();
    }

    private function ensureIndex(string $indexName, string $column): void
    {
        helper('migration');

        if (indexExists('suppliers_payments', $indexName) || ($indexName === 'supplier_id' && indexExists('suppliers_payments', 'person_id'))) {
            return;
        }

        $table = $this->db->prefixTable('suppliers_payments');
        $this->db->query("ALTER TABLE {$table} ADD KEY {$indexName} ({$column})");
    }
}
