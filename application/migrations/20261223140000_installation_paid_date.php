<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

class Migration_installation_paid_date extends CI_Migration
{
	public function __construct()
	{
		parent::__construct();
	}

	public function up()
	{
		error_log('Migrating installation ledger paid date');

		if($this->db->table_exists('installation_ledger') && !$this->db->field_exists('paid_date', 'installation_ledger'))
		{
			execute_script(APPPATH . 'migrations/sqlscripts/3.3.2_installation_paid_date.sql');
		}
	}

	public function down()
	{
	}
}
