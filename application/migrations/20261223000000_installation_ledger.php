<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

class Migration_installation_ledger extends CI_Migration
{
	public function __construct()
	{
		parent::__construct();
	}

	public function up()
	{
		error_log('Migrating installation ledger');
		execute_script(APPPATH . 'migrations/sqlscripts/3.3.2_installation_ledger.sql');
	}

	public function down()
	{
	}
}
