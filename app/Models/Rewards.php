<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Rewards class
 */

class Rewards extends Model
{
    protected $table = 'sales_reward_points';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;
    protected $useSoftDeletes = false;
    protected $allowedFields = [
        'sale_id',
        'earned',
        'used',
    ];

    /**
     * Removes the points booked for a sale and returns how many it had earned.
     */
    public function takeBySale(int $saleId): float
    {
        $earned = (float) ($this->builder()->selectSum('earned')->where('sale_id', $saleId)->get()->getRow()->earned ?? 0);
        $this->builder()->where('sale_id', $saleId)->delete();

        return $earned;
    }

    /**
     * Inserts or updates a rewards
     */
    public function save_value(array &$rewardsData, bool $rewardsId = false): bool
    {
        $builder = $this->db->table('sales_reward_points');
        if (!$rewardsId || !$this->exists($rewardsId)) {
            if ($builder->insert($rewardsData)) {
                $rewardsData['id'] = $this->db->insertID();

                return true;
            }

            return false;
        }

        $builder->where('id', $rewardsId);

        return $builder->update($rewardsData);
    }
}
