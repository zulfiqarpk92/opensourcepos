<?php if ( ! defined('BASEPATH')) exit('No direct script access allowed');

require_once("Report.php");

class Detailed_installation extends Report
{
	const ITEM_KEYWORD = 'Installation & Maintenance';

	public function __construct()
	{
		parent::__construct();
		$this->load->model('Installation_ledger');
	}

	public function getDataColumns()
	{
		return array(
			array('sale_date' => $this->lang->line('reports_date'), 'sortable' => TRUE),
			array('sale_id' => $this->lang->line('reports_receipt_id'), 'sortable' => TRUE),
			array('customer_name' => $this->lang->line('reports_customer'), 'sortable' => TRUE),
			array('phone_number' => $this->lang->line('reports_mobile_number'), 'sortable' => TRUE),
			array('install_amount' => $this->lang->line('reports_installation_amount'), 'sorter' => 'number_sorter'),
			array('paid_amount' => $this->lang->line('reports_installation_paid'), 'sorter' => 'number_sorter'),
			array('paid_date' => $this->lang->line('reports_installation_paid_date'), 'sortable' => TRUE),
			array('khata_amount' => $this->lang->line('reports_installation_khata'), 'sorter' => 'number_sorter'),
			array('actions' => $this->lang->line('reports_installation_actions'), 'sortable' => FALSE)
		);
	}

	public function getData(array $inputs)
	{
		$this->_select();
		$this->_from();
		$this->_where($inputs);
		$this->db->group_by('sales.sale_id');
		$this->db->order_by('sales.sale_time', 'DESC');

		return $this->_apply_ledger($this->db->get()->result_array());
	}

	public function getSaleRow($sale_id)
	{
		$this->_select();
		$this->_from();
		$this->db->where('sales.sale_status', COMPLETED);
		$this->db->where('sales.sale_id', (int)$sale_id);
		$this->db->group_start();
		$this->db->like('items.name', self::ITEM_KEYWORD);
		$this->db->or_like('sales_items.description', self::ITEM_KEYWORD);
		$this->db->group_end();
		$this->db->group_by('sales.sale_id');

		$rows = $this->_apply_ledger($this->db->get()->result_array());

		return empty($rows) ? NULL : $rows[0];
	}

	public function getSummaryData(array $inputs)
	{
		$total = 0;
		$paid = 0;
		$khata = 0;
		foreach($this->getData($inputs) as $row)
		{
			$total += $row['install_amount'];
			$paid += $row['paid_amount'];
			$khata += $row['khata_amount'];
		}

		return array('total' => $total, 'paid' => $paid, 'khata' => $khata);
	}

	private function _apply_ledger(array $rows)
	{
		$sale_ids = array();
		foreach($rows as $row)
		{
			$sale_ids[] = (int)$row['sale_id'];
		}

		$ledger = $this->Installation_ledger->get_map($sale_ids);

		foreach($rows as &$row)
		{
			$sale_id = (int)$row['sale_id'];
			$original_amount = (float)$row['install_amount'];
			$override_amount = NULL;
			$paid_amount = 0;
			$paid_date = NULL;

			if(isset($ledger[$sale_id]))
			{
				if($ledger[$sale_id]['override_amount'] !== NULL && $ledger[$sale_id]['override_amount'] !== '')
				{
					$override_amount = (float)$ledger[$sale_id]['override_amount'];
				}
				$paid_amount = (float)$ledger[$sale_id]['paid_amount'];
				if(!empty($ledger[$sale_id]['paid_date']) && $ledger[$sale_id]['paid_date'] != '0000-00-00')
				{
					$paid_date = $ledger[$sale_id]['paid_date'];
				}
			}

			$amount = $override_amount === NULL ? $original_amount : $override_amount;
			if($paid_amount > $amount)
			{
				$paid_amount = $amount;
			}
			if($paid_amount <= 0)
			{
				$paid_date = NULL;
			}

			$row['original_amount'] = $original_amount;
			$row['install_amount'] = $amount;
			$row['paid_amount'] = $paid_amount;
			$row['paid_date'] = $paid_date;
			$row['khata_amount'] = max(0, $amount - $paid_amount);
		}
		unset($row);

		return $rows;
	}

	private function _select()
	{
		$install_amount = 'CASE WHEN sales_items.discount_type = ' . PERCENT
			. ' THEN sales_items.item_unit_price * sales_items.quantity_purchased * (1 - sales_items.discount / 100)'
			. ' ELSE sales_items.item_unit_price * sales_items.quantity_purchased - sales_items.discount END';

		$this->db->select('sales.sale_id');
		$this->db->select('DATE(sales.sale_time) AS sale_date', FALSE);
		$this->db->select("CONCAT(COALESCE(people.first_name, 'Walk-in'), ' ', COALESCE(people.last_name, 'Customer')) AS customer_name", FALSE);
		$this->db->select("COALESCE(people.phone_number, '') AS phone_number", FALSE);
		$this->db->select('SUM(' . $install_amount . ') AS install_amount', FALSE);
	}

	private function _from()
	{
		$this->db->from('sales AS sales');
		$this->db->join('sales_items AS sales_items', 'sales.sale_id = sales_items.sale_id');
		$this->db->join('items AS items', 'sales_items.item_id = items.item_id');
		$this->db->join('people AS people', 'sales.customer_id = people.person_id', 'left');
	}

	private function _where(array $inputs)
	{
		$this->db->where('sales.sale_status', COMPLETED);

		$this->db->group_start();
		$this->db->like('items.name', self::ITEM_KEYWORD);
		$this->db->or_like('sales_items.description', self::ITEM_KEYWORD);
		$this->db->group_end();

		if(empty($this->config->item('date_or_time_format')))
		{
			$this->db->where('DATE(sales.sale_time) BETWEEN ' . $this->db->escape($inputs['start_date']) . ' AND ' . $this->db->escape($inputs['end_date']));
		}
		else
		{
			$this->db->where('sales.sale_time BETWEEN ' . $this->db->escape(rawurldecode($inputs['start_date'])) . ' AND ' . $this->db->escape(rawurldecode($inputs['end_date'])));
		}
	}
}
