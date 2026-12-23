<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class RayyanSupplierCategoryToInt extends Migration
{
    public function up(): void
    {
        if (!$this->db->tableExists('suppliers') || !$this->db->fieldExists('category', 'suppliers')) {
            return;
        }

        if ($this->categoryColumnIsNumeric() && !$this->hasTextCategoryValues()) {
            return;
        }

        $labCategory  = $this->configValue('lab_category');
        $xrayCategory = $this->configValue('xray_category');

        $rows = $this->db->table('suppliers')->select('person_id, category')->get()->getResultArray();

        foreach ($rows as $row) {
            $personId = (int) $row['person_id'];
            $mapped   = $this->mapCategory((string) $row['category'], $labCategory, $xrayCategory, $personId);
            $this->db->table('suppliers')->where('person_id', $personId)->update(['category' => $mapped]);
        }
    }

    public function down(): void
    {
    }

    private function categoryColumnIsNumeric(): bool
    {
        foreach ($this->db->getFieldData('suppliers') as $field) {
            if ($field->name === 'category') {
                return in_array(strtolower((string) $field->type), ['tinyint', 'smallint', 'int', 'integer', 'bigint'], true);
            }
        }

        return false;
    }

    private function hasTextCategoryValues(): bool
    {
        $rows = $this->db->table('suppliers')->select('category')->get()->getResultArray();

        foreach ($rows as $row) {
            $value = trim((string) $row['category']);
            if ($value !== '' && !is_numeric($value)) {
                return true;
            }
        }

        return false;
    }

    private function configValue(string $key): string
    {
        if (!$this->db->tableExists('app_config')) {
            return '';
        }

        $row = $this->db->table('app_config')->where('key', $key)->get()->getRowArray();

        return trim((string) ($row['value'] ?? ''));
    }

    private function mapCategory(string $category, string $labCategory, string $xrayCategory, int $personId): int
    {
        $value = trim($category);

        if ($value === '0' || $value === '' || strcasecmp($value, 'Store') === 0) {
            return GOODS_SUPPLIER;
        }

        if ($value === '1') {
            return COST_SUPPLIER;
        }

        if ($labCategory !== '' && $value === $labCategory) {
            return LAB_SUPPLIER;
        }

        if ($xrayCategory !== '' && $value === $xrayCategory) {
            return XRAY_SUPPLIER;
        }

        if ($value === '2') {
            return LAB_SUPPLIER;
        }

        if ($value === '3') {
            return XRAY_SUPPLIER;
        }

        log_message('error', "Unmapped supplier category '{$value}' for person_id {$personId}; using Goods.");

        return GOODS_SUPPLIER;
    }
}
