<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class RayyanReceiptClosingBalance extends Migration
{
    public function up(): void
    {
        $this->db->table('app_config')->ignore(true)->insert(['key' => 'receipt_show_closing_balance', 'value' => '1']);
    }

    public function down(): void
    {
        $this->db->table('app_config')->where('key', 'receipt_show_closing_balance')->delete();
    }
}
