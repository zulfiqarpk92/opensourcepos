<?php if ( ! defined('BASEPATH')) exit('No direct script access allowed');

/**
 * Report-only ledger for Installation & Maintenance amounts.
 * Writes here never touch sales, receipts, or invoices.
 */
class Installation_ledger extends CI_Model
{
	public function __construct()
	{
		parent::__construct();
		$this->ensure_table();
	}

	public function ensure_table()
	{
		$table = $this->db->dbprefix('installation_ledger');
		$this->db->query('CREATE TABLE IF NOT EXISTS `' . $table . '` (
			`sale_id` INT(11) NOT NULL,
			`override_amount` DECIMAL(15,2) NULL DEFAULT NULL,
			`paid_amount` DECIMAL(15,2) NOT NULL DEFAULT \'0.00\',
			`paid_date` DATE NULL DEFAULT NULL,
			`updated_at` DATETIME NOT NULL,
			PRIMARY KEY (`sale_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8');

		$fields = $this->db->list_fields('installation_ledger');
		if(!in_array('paid_date', $fields))
		{
			$this->db->query('ALTER TABLE `' . $table . '` ADD `paid_date` DATE NULL DEFAULT NULL AFTER `paid_amount`');
		}
	}

	public function get_map(array $sale_ids)
	{
		$map = array();
		if(empty($sale_ids))
		{
			return $map;
		}

		$this->db->from('installation_ledger');
		$this->db->where_in('sale_id', $sale_ids);
		foreach($this->db->get()->result_array() as $row)
		{
			$map[(int)$row['sale_id']] = $row;
		}

		return $map;
	}

	public function get_info($sale_id)
	{
		$this->db->from('installation_ledger');
		$this->db->where('sale_id', (int)$sale_id);
		$row = $this->db->get()->row_array();

		if(empty($row))
		{
			return array(
				'sale_id' => (int)$sale_id,
				'override_amount' => NULL,
				'paid_amount' => 0,
				'paid_date' => NULL
			);
		}

		return $row;
	}

	public function save_entry($sale_id, $override_amount, $paid_amount, $paid_date = NULL)
	{
		$sale_id = (int)$sale_id;
		$paid_amount = round((float)$paid_amount, 2);
		if($paid_amount < 0)
		{
			$paid_amount = 0;
		}

		if($paid_amount <= 0)
		{
			$paid_date = NULL;
		}
		elseif($paid_date === NULL || $paid_date === '' || $paid_date === '0000-00-00')
		{
			$paid_date = NULL;
		}

		$data = array(
			'sale_id' => $sale_id,
			'override_amount' => $override_amount === NULL ? NULL : round((float)$override_amount, 2),
			'paid_amount' => $paid_amount,
			'paid_date' => $paid_date,
			'updated_at' => date('Y-m-d H:i:s')
		);

		$exists_row = $this->db->from('installation_ledger')->where('sale_id', $sale_id)->count_all_results() == 1;

		if($exists_row)
		{
			$this->db->where('sale_id', $sale_id);
			return $this->db->update('installation_ledger', $data);
		}

		return $this->db->insert('installation_ledger', $data);
	}
}
