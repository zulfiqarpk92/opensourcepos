<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

class Migration_receivings_deleted extends CI_Migration
{
	public function __construct()
	{
		parent::__construct();
	}

	public function up()
	{
		error_log('Migrating receivings deleted column');
		if(!$this->db->field_exists('deleted', 'receivings'))
		{
			execute_script(APPPATH . 'migrations/sqlscripts/3.3.2_receivings_deleted.sql');
		}
	}

	public function down()
	{
	}
}
