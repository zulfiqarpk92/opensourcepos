<?php

namespace App\Models;

use CodeIgniter\Model;

class Supplier_payment extends Model
{
    protected $table            = 'suppliers_payments';
    protected $primaryKey       = 'supplier_payment_id';
    protected $useAutoIncrement = true;
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'supplier_id',
        'receiving_id',
        'amount_tendered',
        'payment_date',
        'reference',
        'comments',
    ];

    public function insertPayment(array $payment): false|int
    {
        $builder = $this->db->table('suppliers_payments');
        if (!$builder->insert($payment)) {
            return false;
        }

        return (int) $this->db->insertID();
    }

    public function deletePayment(int $paymentId): bool
    {
        return $this->db->table('suppliers_payments')->where('supplier_payment_id', $paymentId)->delete();
    }

    public function deleteByReceiving(int $receivingId): bool
    {
        return $this->db->table('suppliers_payments')->where('receiving_id', $receivingId)->delete();
    }

    /**
     * Keeps the payments of a receiving with its supplier when that supplier is corrected.
     */
    public function moveReceivingPayments(int $receivingId, int $supplierId): bool
    {
        return $this->db->table('suppliers_payments')
            ->where('receiving_id', $receivingId)
            ->update(['supplier_id' => $supplierId]);
    }

    public function getPayment(int $paymentId): ?array
    {
        $row = $this->db->table('suppliers_payments')
            ->where('supplier_payment_id', $paymentId)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    public function getBySupplier(int $supplierId, ?string $asOf = null): array
    {
        $builder = $this->db->table('suppliers_payments')
            ->where('supplier_id', $supplierId)
            ->orderBy('payment_date', 'asc');

        if ($asOf !== null) {
            $builder->where('payment_date <=', $asOf);
        }

        return $builder->get()->getResultArray();
    }

    public function getByReceiving(int $receivingId): array
    {
        return $this->db->table('suppliers_payments')
            ->where('receiving_id', $receivingId)
            ->orderBy('payment_date', 'asc')
            ->get()
            ->getResultArray();
    }

    /**
     * With $asOf, only payments up to and including that time count.
     */
    public function sumBySupplier(int $supplierId, ?string $asOf = null): string
    {
        $builder = $this->db->table('suppliers_payments')
            ->selectSum('amount_tendered')
            ->where('supplier_id', $supplierId);

        if ($asOf !== null) {
            $builder->where('payment_date <=', $asOf);
        }

        $row = $builder->get()->getRowArray();

        return number_format((float) ($row['amount_tendered'] ?? 0), 2, '.', '');
    }

    public function sumBySuppliers(array $supplierIds): array
    {
        $supplierIds = array_values(array_filter(array_map('intval', $supplierIds), static fn (int $id): bool => $id > 0));
        if ($supplierIds === []) {
            return [];
        }

        $totals = [];

        foreach ($this->db->table('suppliers_payments')
            ->select('supplier_id')
            ->selectSum('amount_tendered')
            ->whereIn('supplier_id', $supplierIds)
            ->groupBy('supplier_id')
            ->get()
            ->getResultArray() as $row) {
            $totals[(int) $row['supplier_id']] = number_format((float) ($row['amount_tendered'] ?? 0), 2, '.', '');
        }

        return $totals;
    }

    public function sumByReceiving(int $receivingId): string
    {
        $row = $this->db->table('suppliers_payments')
            ->selectSum('amount_tendered')
            ->where('receiving_id', $receivingId)
            ->get()
            ->getRowArray() ?? [];

        return number_format((float) ($row['amount_tendered'] ?? 0), 2, '.', '');
    }
}
