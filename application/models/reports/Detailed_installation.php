<?php if ( ! defined('BASEPATH')) exit('No direct script access allowed');

require_once("Report.php");

class Detailed_installation extends Report
{
	const ITEM_KEYWORD = 'Installation & Maintenance';

	public function getDataColumns()
	{
		return array(
			array('sale_date' => $this->lang->line('reports_date'), 'sortable' => TRUE),
			array('sale_id' => $this->lang->line('reports_receipt_id'), 'sortable' => TRUE),
			array('customer_name' => $this->lang->line('reports_customer'), 'sortable' => TRUE),
			array('phone_number' => $this->lang->line('reports_mobile_number'), 'sortable' => TRUE),
			array('install_amount' => $this->lang->line('reports_installation_amount'), 'sorter' => 'number_sorter')
		);
	}

	public function getData(array $inputs)
	{
		$this->_select();
		$this->_from();
		$this->_where($inputs);
		$this->db->group_by('sales.sale_id');
		$this->db->order_by('sales.sale_time', 'DESC');

		return $this->db->get()->result_array();
	}

	public function getSummaryData(array $inputs)
	{
		$total = 0;
		foreach($this->getData($inputs) as $row)
		{
			$total += $row['install_amount'];
		}

		return array('total' => $total);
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
