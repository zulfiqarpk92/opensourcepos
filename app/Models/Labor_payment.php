<?php

namespace App\Models;

use CodeIgniter\Model;

class Labor_payment extends Model
{
    protected $table            = 'labors_payments';
    protected $primaryKey       = 'payment_id';
    protected $useAutoIncrement = true;
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'labor_id',
        'credit',
        'amount',
        'payment_date',
        'reference',
        'comments',
    ];

    public function insertPayment(array $payment): false|int
    {
        if (!$this->db->table('labors_payments')->insert($payment)) {
            return false;
        }

        return (int) $this->db->insertID();
    }

    public function getPayment(int $paymentId): ?array
    {
        return $this->db->table('labors_payments')->where('payment_id', $paymentId)->get()->getRowArray();
    }

    public function deletePayment(int $paymentId): bool
    {
        return $this->db->table('labors_payments')->where('payment_id', $paymentId)->delete();
    }

    public function getByLabor(int $laborId): array
    {
        return $this->db->table('labors_payments')
            ->where('labor_id', $laborId)
            ->orderBy('payment_date', 'asc')
            ->orderBy('payment_id', 'asc')
            ->get()
            ->getResultArray();
    }

    /**
     * Earned (credit) and paid out (debit) amounts of each labor that has any.
     *
     * @return array<int, array{credit: string, debit: string}>
     */
    public function totalsByLabors(array $laborIds): array
    {
        $laborIds = array_values(array_filter(array_map('intval', $laborIds), static fn (int $id): bool => $id > 0));

        if ($laborIds === []) {
            return [];
        }

        $rows = $this->db->table('labors_payments')
            ->select('labor_id')
            ->select('SUM(CASE WHEN credit = 1 THEN amount ELSE 0 END) AS credit', false)
            ->select('SUM(CASE WHEN credit = 0 THEN amount ELSE 0 END) AS debit', false)
            ->whereIn('labor_id', $laborIds)
            ->groupBy('labor_id')
            ->get()
            ->getResultArray();
        $totals = [];

        foreach ($rows as $row) {
            $totals[(int) $row['labor_id']] = ['credit' => (string) $row['credit'], 'debit' => (string) $row['debit']];
        }

        return $totals;
    }
}
