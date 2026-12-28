<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

class Migration_sales_discount extends CI_Migration
{
	public function __construct()
	{
		parent::__construct();
	}

	public function up()
	{
		error_log('Migrating sales discount permission');

		$this->db->from('permissions');
		$this->db->where('permission_id', 'sales_discount');
		if($this->db->count_all_results() == 0)
		{
			execute_script(APPPATH . 'migrations/sqlscripts/3.3.2_salesdiscount.sql');
		}
	}

	public function down()
	{
	}
}
