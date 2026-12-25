<?php if ( ! defined('BASEPATH')) exit('No direct script access allowed');

require_once('Secure_Controller.php');

class Reports extends Secure_Controller
{
	public function __construct()
	{
		parent::__construct('reports');

		$method_name = $this->uri->segment(2);
		$exploder = explode('_', $method_name);

		if(sizeof($exploder) > 1)
		{
			preg_match('/(?:inventory)|([^_.]*)(?:_graph|_row)?$/', $method_name, $matches);
			preg_match('/^(.*?)([sy])?$/', array_pop($matches), $matches);
			$submodule_id = $matches[1] . ((count($matches) > 2) ? $matches[2] : 's');

			// check access to report submodule
			if(!$this->Employee->has_grant('reports_' . $submodule_id, $this->Employee->get_logged_in_employee_info()->person_id))
			{
				// redirect('no_access/reports/reports_' . $submodule_id);
			}
		}

		$this->load->helper('report');
	}

	//Initial Report listing screen
	public function index()
	{
		$data['grants'] = $this->xss_clean($this->Employee->get_employee_grants($this->session->userdata('person_id')));

		$this->load->view('reports/listing', $data);
	}

  public function summary_daily_store($start_date, $end_date, $sale_type = 'complete', $location_id = 'all', $discount_type = '', $stock_type = ''){
    $inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type, 'location_id' => $location_id);
    $inputs['report_for'] = 'store';
    $this->summary_daily($inputs);
  }

  public function summary_daily_lab($start_date, $end_date, $sale_type = 'complete', $location_id = 'all', $discount_type = '', $stock_type = ''){
    $inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type, 'location_id' => $location_id);
    $inputs['report_for'] = 'lab';
    $this->summary_daily($inputs);
  }

  public function summary_daily_xray($start_date, $end_date, $sale_type = 'complete', $location_id = 'all', $discount_type = '', $stock_type = ''){
    $inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type, 'location_id' => $location_id);
    $inputs['report_for'] = 'xray';
    $this->summary_daily($inputs);
  }

  public function summary_daily($inputs)
  {
    $this->load->model('reports/Summary_daily');
    $model = $this->Summary_daily;
    $model->summary_for = $inputs['report_for'];

    $report_data = $model->getData($inputs);
    $expenses = $model->getExpenses($inputs);
    $indexed_report = [];
    $tpl = ['date' => '', 'sales' => 0, 'expenses' => 0];
    $tpl['spayments'] = 0;
    foreach($report_data as $r){
      $key = $r['sale_date'];
      if(isset($indexed_report[$key]) == FALSE){
        $indexed_report[$key] = $tpl;
        $indexed_report[$key]['date'] = $key;
      }
      $indexed_report[$key]['sales'] += $r['total'];
    }
    $monthly_expenses = 0;
    foreach($expenses as $r){
      $key = $r['expense_date'];
      if(isset($indexed_report[$key]) == FALSE){
        $indexed_report[$key] = $tpl;
        $indexed_report[$key]['date'] = $key;
      }
      $indexed_report[$key]['expenses'] += $r['total_amount'];
      $monthly_expenses += $r['monthly_exp'];
    }
    $supplier_payments = $model->get_supplier_payments($inputs);
    foreach($supplier_payments as $r){
      $key = $r['payment_date'];
      if(isset($indexed_report[$key]) == FALSE){
        $indexed_report[$key] = $tpl;
        $indexed_report[$key]['date'] = $key;
      }
      $indexed_report[$key]['spayments'] += $r['total_amount'];
    }
    ksort($indexed_report);
    
    $summary = ['revenue' => 0, 'expenses' => 0, 'spayments' => 0, 'monthly' => 0, 'profit' => 0];
    $tabular_data = array();
    $k = 0;
    foreach($indexed_report as $i => $row){      
      $profit = $row['sales'] - $row['expenses'] - $row['spayments'];
      $tabular_data[$k] = array(
        'date'      => to_date(strtotime($row['date'])),
        'sales'     => to_currency($row['sales']),
        'expenses'  => to_currency($row['expenses']),
        'spayments' => to_currency($row['spayments']),
        'profit'    => to_currency($profit)
      );
      $summary['revenue'] += $row['sales'];
      $summary['expenses'] += $row['expenses'];
      $summary['spayments'] += $row['spayments'];
      $summary['profit'] += $profit;
      $k++;
    }
    $summary['monthly'] = $monthly_expenses;
    $summary['profit'] -= $monthly_expenses;

    $data = array(
      'title'         => ucwords($inputs['report_for']) . ' Daily Summary',
      'subtitle'      => $this->_get_subtitle_report($inputs),
      'headers'       => $this->xss_clean($model->getDataColumns()),
      'data'          => $tabular_data,
      'summary_data'  => $summary
    );
    $this->load->view('reports/tabular', $data);
  }

	//Summary sales report
	public function summary_sales($start_date, $end_date, $sale_type, $location_id = 'all')
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type, 'location_id' => $location_id);
		
		$this->load->model('reports/Summary_sales');
		$model = $this->Summary_sales;

		$report_data = $model->getData($inputs);
		$summary = $this->xss_clean($model->getSummaryData($inputs));

		$tabular_data = array();
		foreach($report_data as $row)
		{
			$tabular_data[] = $this->xss_clean(array(
				'sale_date' => to_date(strtotime($row['sale_date'])),
				'quantity' => to_quantity_decimals($row['quantity_purchased']),
				'subtotal' => to_currency($row['subtotal']),
				'tax' => to_currency_tax($row['tax']),
				'total' => to_currency($row['total']),
				'cost' => to_currency($row['cost']),
				'profit' => to_currency($row['profit'])
			));
		}

		$data = array(
			'title' => $this->lang->line('reports_sales_summary_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'headers' => $this->xss_clean($model->getDataColumns()),
			'data' => $tabular_data,
			'summary_data' => $summary
		);
		$this->load->view('reports/tabular', $data);
	}

	// Installation & Maintenance receipts for the selected date range
	public function summary_installation($start_date, $end_date)
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date);

		$this->load->model('reports/Detailed_installation');
		$model = $this->Detailed_installation;

		$report_data = $model->getData($inputs);
		$summary = $model->getSummaryData($inputs);

		$tabular_data = array();
		foreach($report_data as $row)
		{
			$sale_id = (int)$row['sale_id'];
			$khata = (float)$row['khata_amount'];
			$paid_amount = (float)$row['paid_amount'];
			$paid_date_value = '';
			$paid_date_display = '';
			if(!empty($row['paid_date']) && $row['paid_date'] != '0000-00-00')
			{
				$paid_date_value = to_date(strtotime($row['paid_date']));
				$paid_date_display = $paid_date_value;
			}

			$actions = '<div class="print_hide installation-actions">'
				. '<button type="button" class="btn btn-default btn-xs install-edit" data-sale-id="' . $sale_id . '" data-amount="' . htmlspecialchars((string)$row['install_amount'], ENT_QUOTES, 'UTF-8') . '">' . $this->lang->line('reports_installation_edit') . '</button> ';

			if($khata > 0)
			{
				$actions .= '<button type="button" class="btn btn-success btn-xs install-paid" data-sale-id="' . $sale_id . '" data-paid-date="' . htmlspecialchars($paid_date_value, ENT_QUOTES, 'UTF-8') . '">' . $this->lang->line('reports_installation_paid') . '</button> ';
				$actions .= '<button type="button" class="btn btn-info btn-xs install-custom-paid" data-sale-id="' . $sale_id . '" data-khata="' . htmlspecialchars((string)$khata, ENT_QUOTES, 'UTF-8') . '" data-khata-label="' . htmlspecialchars(to_currency($khata), ENT_QUOTES, 'UTF-8') . '" data-paid-date="' . htmlspecialchars($paid_date_value, ENT_QUOTES, 'UTF-8') . '">' . $this->lang->line('reports_installation_custom_paid') . '</button> ';
			}
			else
			{
				$actions .= '<span class="label label-success">' . $this->lang->line('reports_installation_paid') . '</span> ';
			}

			if($paid_amount > 0)
			{
				$actions .= '<button type="button" class="btn btn-warning btn-xs install-paid-date" data-sale-id="' . $sale_id . '" data-paid-date="' . htmlspecialchars($paid_date_value, ENT_QUOTES, 'UTF-8') . '">' . $this->lang->line('reports_installation_change_date') . '</button> ';
			}

			$task_message = "Task\n"
				. 'POS ' . $sale_id . "\n"
				. 'Customer: ' . trim($row['customer_name']) . "\n"
				. 'Phone: ' . $row['phone_number'] . "\n"
				. 'Date: ' . to_date(strtotime($row['sale_date'])) . "\n"
				. 'Amount: ' . to_currency($row['install_amount']) . "\n"
				. 'Paid: ' . to_currency($row['paid_amount']) . "\n"
				. 'Khata: ' . to_currency($row['khata_amount']);

			$actions .= '<button type="button" class="btn btn-success btn-xs whatsapp-send-btn"'
				. ' data-phone="' . htmlspecialchars($row['phone_number'], ENT_QUOTES, 'UTF-8') . '"'
				. ' data-name="' . htmlspecialchars(trim($row['customer_name']), ENT_QUOTES, 'UTF-8') . '"'
				. ' data-doc="task"'
				. ' data-message="' . htmlspecialchars($task_message, ENT_QUOTES, 'UTF-8') . '"'
				. ' title="' . htmlspecialchars(whatsapp_lang_line('common_whatsapp', 'WhatsApp'), ENT_QUOTES, 'UTF-8') . '">'
				. '<span class="glyphicon glyphicon-comment"></span> WhatsApp</button>';

			$actions .= '</div>';

			$tabular_row = $this->xss_clean(array(
				'sale_date' => to_date(strtotime($row['sale_date'])),
				'sale_id' => 'POS ' . $sale_id,
				'customer_name' => trim($row['customer_name']),
				'phone_number' => $row['phone_number'],
				'install_amount' => to_currency($row['install_amount']),
				'paid_amount' => to_currency($row['paid_amount']),
				'paid_date' => $paid_date_display,
				'khata_amount' => to_currency($row['khata_amount'])
			));
			$tabular_row['actions'] = $actions;
			$tabular_data[] = $tabular_row;
		}

		$data = array(
			'title' => $this->lang->line('reports_installation'),
			'subtitle' => $this->_get_subtitle_report($inputs),
			'headers' => $this->xss_clean($model->getDataColumns()),
			'data' => $tabular_data,
			'summary_data' => $summary
		);

		$this->load->view('reports/installation', $data);
	}

	// Report-only installation ledger updates. Does not change sales, receipts, or invoices.
	public function installation_update()
	{
		$this->load->model('reports/Detailed_installation');
		$this->load->model('Installation_ledger');

		$sale_id = (int)$this->input->post('sale_id');
		$action = $this->input->post('action');
		$row = $this->Detailed_installation->getSaleRow($sale_id);

		if(empty($row))
		{
			echo json_encode(array('success' => FALSE, 'message' => $this->lang->line('reports_installation_invalid_sale')));
			return;
		}

		$ledger = $this->Installation_ledger->get_info($sale_id);
		$override_amount = ($ledger['override_amount'] === NULL || $ledger['override_amount'] === '') ? NULL : (float)$ledger['override_amount'];
		$paid_amount = (float)$row['paid_amount'];
		$current_amount = (float)$row['install_amount'];
		$paid_date = (!empty($ledger['paid_date']) && $ledger['paid_date'] != '0000-00-00') ? $ledger['paid_date'] : NULL;

		if($action == 'edit')
		{
			$amount = $this->_installation_parse_amount($this->input->post('amount'));
			if($amount === FALSE)
			{
				echo json_encode(array('success' => FALSE, 'message' => $this->lang->line('reports_installation_invalid_amount')));
				return;
			}

			$override_amount = $amount;
			if($paid_amount > $amount)
			{
				$paid_amount = $amount;
			}
		}
		elseif($action == 'paid')
		{
			$paid_date = $this->_installation_parse_date($this->input->post('paid_date'));
			if($paid_date === FALSE)
			{
				echo json_encode(array('success' => FALSE, 'message' => $this->lang->line('reports_installation_invalid_date')));
				return;
			}

			$paid_amount = $current_amount;
		}
		elseif($action == 'custom_paid')
		{
			$amount = $this->_installation_parse_amount($this->input->post('amount'));
			if($amount === FALSE || $amount <= 0)
			{
				echo json_encode(array('success' => FALSE, 'message' => $this->lang->line('reports_installation_invalid_amount')));
				return;
			}

			$remaining = (float)$row['khata_amount'];
			if($amount - $remaining > 0.009)
			{
				echo json_encode(array('success' => FALSE, 'message' => $this->lang->line('reports_installation_paid_exceeds')));
				return;
			}

			$paid_date = $this->_installation_parse_date($this->input->post('paid_date'));
			if($paid_date === FALSE)
			{
				echo json_encode(array('success' => FALSE, 'message' => $this->lang->line('reports_installation_invalid_date')));
				return;
			}

			$paid_amount = round($paid_amount + $amount, 2);
		}
		elseif($action == 'paid_date')
		{
			if($paid_amount <= 0)
			{
				echo json_encode(array('success' => FALSE, 'message' => $this->lang->line('reports_installation_no_payment')));
				return;
			}

			$paid_date = $this->_installation_parse_date($this->input->post('paid_date'));
			if($paid_date === FALSE)
			{
				echo json_encode(array('success' => FALSE, 'message' => $this->lang->line('reports_installation_invalid_date')));
				return;
			}
		}
		else
		{
			echo json_encode(array('success' => FALSE, 'message' => $this->lang->line('reports_installation_invalid_amount')));
			return;
		}

		$this->Installation_ledger->save_entry($sale_id, $override_amount, $paid_amount, $paid_date);

		echo json_encode(array('success' => TRUE, 'message' => $this->lang->line('reports_installation_saved')));
	}

	private function _installation_parse_amount($value)
	{
		if($value === NULL || $value === '')
		{
			return FALSE;
		}

		$value = str_replace(',', '', trim($value));
		if(!is_numeric($value))
		{
			return FALSE;
		}

		$amount = round((float)$value, 2);
		if($amount < 0)
		{
			return FALSE;
		}

		return $amount;
	}

	private function _installation_parse_date($value)
	{
		if($value === NULL || trim($value) === '')
		{
			return FALSE;
		}

		$value = trim($value);
		$formats = array(
			$this->config->item('dateformat'),
			$this->config->item('dateformat') . ' ' . $this->config->item('timeformat'),
			'Y-m-d',
			'd/m/Y',
			'm/d/Y'
		);

		foreach($formats as $format)
		{
			$date_formatter = date_create_from_format('!' . $format, $value);
			$errors = DateTime::getLastErrors();
			if($date_formatter instanceof DateTime && (empty($errors) || (empty($errors['warning_count']) && empty($errors['error_count']))))
			{
				return $date_formatter->format('Y-m-d');
			}
		}

		return FALSE;
	}

	//Summary Categories report
	public function summary_categories($start_date, $end_date, $sale_type, $location_id = 'all', $discount_type = 0, $stock_type = 'all')
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type, 'location_id' => $location_id);
    $inputs['stock_type'] = $stock_type;

		$this->load->model('reports/Summary_categories');
		$model = $this->Summary_categories;

    $report_data = $model->getData($inputs);
    // echo $this->db->last_query();exit;
		$summary = $this->xss_clean($model->getSummaryData($inputs));

		$tabular_data = array();
		foreach($report_data as $row)
		{
			$tabular_data[] = $this->xss_clean(array(
				'category' => $row['category'],
				'quantity' => to_quantity_decimals($row['quantity_purchased']),
				'subtotal' => to_currency($row['subtotal']),
				'tax' => to_currency_tax($row['tax']),
				'total' => to_currency($row['total']),
				'cost' => to_currency($row['cost']),
				'profit' => to_currency($row['profit'])
			));
		}

		$data = array(
			'title' => $this->lang->line('reports_categories_summary_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'headers' => $this->xss_clean($model->getDataColumns()),
			'data' => $tabular_data,
			'summary_data' => $summary
		);

		$this->load->view('reports/tabular', $data);
	}

	//Summary Expenses by Categories report
	public function summary_expenses_categories($start_date, $end_date, $sale_type)
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type);

		$this->load->model('reports/Summary_expenses_categories');
		$model = $this->Summary_expenses_categories;

		$report_data = $model->getData($inputs);
		$summary = $this->xss_clean($model->getSummaryData($inputs));

		$tabular_data = array();
		foreach($report_data as $row)
		{
			$tabular_data[] = $this->xss_clean(array(
				'category_name' => $row['category_name'],
				'count' => $row['count'],
				'total_amount' => to_currency($row['total_amount']),
				'total_tax_amount' => to_currency($row['total_tax_amount'])
			));
		}

		$data = array(
			'title' => $this->lang->line('reports_expenses_categories_summary_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'headers' => $this->xss_clean($model->getDataColumns()),
			'data' => $tabular_data,
			'summary_data' => $summary
		);

		$this->load->view('reports/tabular', $data);
	}

	//Summary Customers report
	public function summary_customers($start_date, $end_date, $sale_type, $location_id = 'all')
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type, 'location_id' => $location_id);

		$this->load->model('reports/Summary_customers');
		$model = $this->Summary_customers;

		$report_data = $model->getData($inputs);
		$summary = $this->xss_clean($model->getSummaryData($inputs));

		$tabular_data = array();
		foreach($report_data as $row)
		{
			$tabular_data[] = $this->xss_clean(array(
				'customer_name' => $row['customer'],
				'quantity' => to_quantity_decimals($row['quantity_purchased']),
				'subtotal' => to_currency($row['subtotal']),
				'tax' => to_currency_tax($row['tax']),
				'total' => to_currency($row['total']),
				'cost' => to_currency($row['cost']),
				'profit' => to_currency($row['profit'])
			));
		}

		$data = array(
			'title' => $this->lang->line('reports_customers_summary_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'headers' => $this->xss_clean($model->getDataColumns()),
			'data' => $tabular_data,
			'summary_data' => $summary
		);

		$this->load->view('reports/tabular', $data);
	}

	//Summary Suppliers report
	public function summary_suppliers($start_date, $end_date, $sale_type, $location_id = 'all')
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type, 'location_id' => $location_id);

		$this->load->model('reports/Summary_suppliers');
		$model = $this->Summary_suppliers;

		$report_data = $model->getData($inputs);
		$summary = $this->xss_clean($model->getSummaryData($inputs));

		$tabular_data = array();
		foreach($report_data as $row)
		{
			$tabular_data[] = $this->xss_clean(array(
				'supplier_name' => $row['supplier'],
				'quantity' => to_quantity_decimals($row['quantity_purchased']),
				'subtotal' => to_currency($row['subtotal']),
				'tax' => to_currency_tax($row['tax']),
				'total' => to_currency($row['total']),
				'cost' => to_currency($row['cost']),
				'profit' => to_currency($row['profit'])
			));
		}

		$data = array(
			'title' => $this->lang->line('reports_suppliers_summary_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'headers' => $this->xss_clean($model->getDataColumns()),
			'data' => $tabular_data,
			'summary_data' => $summary
		);

		$this->load->view('reports/tabular', $data);
	}

	//Summary Items report
	public function summary_items($start_date, $end_date, $sale_type, $location_id = 'all', $discount_type = 0, $stock_type = 'all')
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type, 'location_id' => $location_id);
    $inputs['stock_type'] = $stock_type;

		$this->load->model('reports/Summary_items');
		$model = $this->Summary_items;

		$report_data = $model->getData($inputs);
		$summary = $this->xss_clean($model->getSummaryData($inputs));

		$tabular_data = array();
		foreach($report_data as $row)
		{
			$tabular_data[] = $this->xss_clean(array(
				'item_name' => $row['name'],
				'quantity' => to_quantity_decimals($row['quantity_purchased']),
				'subtotal' => to_currency($row['subtotal']),
				'tax'  => to_currency_tax($row['tax']),
				'total' => to_currency($row['total']),
				'cost' => to_currency($row['cost']),
				'profit' => to_currency($row['profit'])
			));
		}

		$data = array(
			'title' => $this->lang->line('reports_items_summary_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'headers' => $this->xss_clean($model->getDataColumns()),
			'data' => $tabular_data,
			'summary_data' => $summary
		);

		$this->load->view('reports/tabular', $data);
	}

	//Summary Employees report
	public function summary_employees($start_date, $end_date, $sale_type, $location_id = 'all')
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type, 'location_id' => $location_id);

		$this->load->model('reports/Summary_employees');
		$model = $this->Summary_employees;

		$report_data = $model->getData($inputs);
		$summary = $this->xss_clean($model->getSummaryData($inputs));

		$tabular_data = array();
		foreach($report_data as $row)
		{
			$tabular_data[] = $this->xss_clean(array(
				'employee_name' => $row['employee'],
				'quantity' => to_quantity_decimals($row['quantity_purchased']),
				'subtotal' => to_currency($row['subtotal']),
				'tax' => to_currency_tax($row['tax']),
				'total' => to_currency($row['total']),
				'cost' => to_currency($row['cost']),
				'profit' => to_currency($row['profit'])
			));
		}

		$data = array(
			'title' => $this->lang->line('reports_employees_summary_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'headers' => $this->xss_clean($model->getDataColumns()),
			'data' => $tabular_data,
			'summary_data' => $summary
		);

		$this->load->view('reports/tabular', $data);
	}

	//Summary Taxes report
	public function summary_taxes($start_date, $end_date, $sale_type, $location_id = 'all')
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type, 'location_id' => $location_id);

		$this->load->model('reports/Summary_taxes');
		$model = $this->Summary_taxes;

		$report_data = $model->getData($inputs);
		$summary = $this->xss_clean($model->getSummaryData($inputs));

		$tabular_data = array();
		foreach($report_data as $row)
		{
			$tabular_data[] = $this->xss_clean(array(
				'tax_percent' => $row['percent'],
				'report_count' => $row['count'],
				'subtotal' => to_currency($row['subtotal']),
				'tax' => to_currency_tax($row['tax']),
				'total' => to_currency($row['total'])
			));
		}

		$data = array(
			'title' => $this->lang->line('reports_taxes_summary_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'headers' => $this->xss_clean($model->getDataColumns()),
			'data' => $tabular_data,
			'summary_data' => $summary
		);

		$this->load->view('reports/tabular', $data);
	}

	//Summary Sales Taxes report
	public function summary_sales_taxes($start_date, $end_date, $sale_type, $location_id = 'all')
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type, 'location_id' => $location_id);

		$this->load->model('reports/Summary_sales_taxes');
		$model = $this->Summary_sales_taxes;

		$report_data = $model->getData($inputs);
		$summary = $this->xss_clean($model->getSummaryData($inputs));

		$tabular_data = array();
		foreach($report_data as $row)
		{
			$tabular_data[] = $this->xss_clean(array(
				'reporting_authority' => $row['reporting_authority'],
				'jurisdiction_name' => $row['jurisdiction_name'],
				'tax_category' => $row['tax_category'],
				'tax_rate' => $row['tax_rate'],
				'tax' => to_currency_tax($row['tax'])
			));
		}

		$data = array(
			'title' => $this->lang->line('reports_sales_taxes_summary_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'headers' => $this->xss_clean($model->getDataColumns()),
			'data' => $tabular_data,
			'summary_data' => $summary
		);

		$this->load->view('reports/tabular', $data);
	}

	public function summary_discounts_input()
	{
		$data = array();
		$stock_locations = $data = $this->xss_clean($this->Stock_location->get_allowed_locations('sales'));
		$stock_locations['all'] = $this->lang->line('reports_all');
		$data['stock_locations'] = array_reverse($stock_locations, TRUE);
		$data['mode'] = 'sale';
		$data['discount_type_options'] = array(
			'0' => $this->lang->line('reports_discount_percent'),
			'1'=> $this->lang->line('reports_discount_fixed'));
		$data['sale_type_options'] = $this->get_sale_type_options();

		$this->load->view('reports/date_input', $data);
	}

	//Summary Discounts report
	public function summary_discounts($start_date, $end_date, $sale_type, $location_id = 'all', $discount_type=0)
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type, 'location_id' => $location_id,'discount_type'=>$discount_type);

		$this->load->model('reports/Summary_discounts');
		$model = $this->Summary_discounts;

		$report_data = $model->getData($inputs);
		$summary = $this->xss_clean($model->getSummaryData($inputs));

		$tabular_data = array();
		foreach($report_data as $row)
		{
			$tabular_data[] = $this->xss_clean(array(
				'total' => to_currency($row['total']),
				'discount' => $row['discount'],
				'count' => $row['count']
			));
		}

		$data = array(
			'title' => $this->lang->line('reports_discounts_summary_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'headers' => $this->xss_clean($model->getDataColumns()),
			'data' => $tabular_data,
			'summary_data' => $summary
		);

		$this->load->view('reports/tabular', $data);
	}

	//Summary Payments report
	public function summary_payments($start_date, $end_date)
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => 'complete', 'location_id' => 'all');

		$this->load->model('reports/Summary_payments');
		$model = $this->Summary_payments;

		$report_data = $model->getData($inputs);
		$summary = $this->xss_clean($model->getSummaryData($inputs));

		$tabular_data = array();
		foreach($report_data as $row)
		{
			if($row['trans_group'] == '<HR>')
			{
				$tabular_data[] = array(
					'trans_group' => '--',
					'trans_type' => '--',
					'trans_count' => '--',
					'trans_amount' => '--',
					'trans_payments' => '--',
					'trans_refunded' => '--',
					'trans_due' => '--'
				);
			}
			else
			{
				if(empty($row['trans_type']))
				{
					$row['trans_type'] = $this->lang->line('reports_trans_nopay_sales');
				}

				$tabular_data[] = $this->xss_clean(array(
					'trans_group' => $row['trans_group'],
					'trans_type' => $row['trans_type'],
					'trans_count' => $row['trans_count'],
					'trans_amount' => to_currency($row['trans_amount']),
					'trans_payments' => to_currency($row['trans_payments']),
					'trans_refunded' => to_currency($row['trans_refunded']),
					'trans_due' => to_currency($row['trans_due'])
				));
			}
		}

		$data = array(
			'title' => $this->lang->line('reports_payments_summary_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'headers' => $this->xss_clean($model->getDataColumns()),
			'data' => $tabular_data,
			'summary_data' => $summary
		);

		$this->load->view('reports/tabular', $data);
	}

	//Input for reports that require only a date range. (see routes.php to see that all graphical summary reports route here)
	public function date_input()
	{
		$data = array();
		$stock_locations = $data = $this->xss_clean($this->Stock_location->get_allowed_locations('sales'));
		$stock_locations['all'] = $this->lang->line('reports_all');
		$data['stock_locations'] = array_reverse($stock_locations, TRUE);
		$data['mode'] = 'sale';
		$data['sale_type_options'] = $this->get_sale_type_options();
		$data['stock_type_options'] = ['all' => 'All', 'stock' => 'Stock', 'non_stock' => 'Non-Stock'];

		$this->load->view('reports/date_input', $data);
	}

	//Input for reports that require only a date range. (see routes.php to see that all graphical summary reports route here)
	public function date_input_only()
	{
		$data = array();

		$this->load->view('reports/date_input', $data);
	}

	//Input for reports that require only a date range. (see routes.php to see that all graphical summary reports route here)
	public function date_input_sales()
	{
		$data = array();
		$stock_locations = $data = $this->xss_clean($this->Stock_location->get_allowed_locations('sales'));
		$stock_locations['all'] =  $this->lang->line('reports_all');
		$data['stock_locations'] = array_reverse($stock_locations, TRUE);
		$data['mode'] = 'sale';
		$data['sale_type_options'] = $this->get_sale_type_options();

		$this->load->view('reports/date_input', $data);
	}

	public function date_input_recv()
	{
		$data = array();
		$stock_locations = $data = $this->xss_clean($this->Stock_location->get_allowed_locations('receivings'));
		$stock_locations['all'] =  $this->lang->line('reports_all');
		$data['stock_locations'] = array_reverse($stock_locations, TRUE);
		$data['mode'] = 'receiving';

		$this->load->view('reports/date_input', $data);
	}

	//Graphical Expenses by Categories report
	public function graphical_summary_expenses_categories($start_date, $end_date, $sale_type)
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type);

		$this->load->model('reports/Summary_expenses_categories');
		$model = $this->Summary_expenses_categories;

		$report_data = $model->getData($inputs);
		$summary = $this->xss_clean($model->getSummaryData($inputs));

		$labels = array();
		$series = array();
		foreach($report_data as $row)
		{
			$row = $this->xss_clean($row);

			$labels[] = $row['category_name'];
			$series[] = array('meta' => $row['category_name'] . ' ' . round($row['total_amount'] / $summary['expenses_total_amount'] * 100, 2) . '%', 'value' => $row['total_amount']);
		}

		$data = array(
			'title' => $this->lang->line('reports_expenses_categories_summary_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'chart_type' => 'reports/graphs/pie',
			'labels_1' => $labels,
			'series_data_1' => $series,
			'summary_data_1' => $summary,
			'show_currency' => TRUE
		);

		$this->load->view('reports/graphical', $data);
	}

	//Graphical summary sales report
	public function graphical_summary_sales($start_date, $end_date, $sale_type, $location_id = 'all')
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type, 'location_id' => $location_id);

		$this->load->model('reports/Summary_sales');
		$model = $this->Summary_sales;

		$report_data = $model->getData($inputs);
		$summary = $this->xss_clean($model->getSummaryData($inputs));

		$labels = array();
		$series = array();
		foreach($report_data as $row)
		{
			$row = $this->xss_clean($row);

			$date = to_date(strtotime($row['sale_date']));
			$labels[] = $date;
			$series[] = array('meta' => $date, 'value' => $row['total']);
		}

		$data = array(
			'title' => $this->lang->line('reports_sales_summary_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'chart_type' => 'reports/graphs/line',
			'labels_1' => $labels,
			'series_data_1' => $series,
			'summary_data_1' => $summary,
			'yaxis_title' => $this->lang->line('reports_revenue'),
			'xaxis_title' => $this->lang->line('reports_date'),
			'show_currency' => TRUE
		);

		$this->load->view('reports/graphical', $data);
	}

	//Graphical summary items report
	public function graphical_summary_items($start_date, $end_date, $sale_type, $location_id = 'all')
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type, 'location_id' => $location_id);

		$this->load->model('reports/Summary_items');
		$model = $this->Summary_items;

		$report_data = $model->getData($inputs);
		$summary = $this->xss_clean($model->getSummaryData($inputs));

		$labels = array();
		$series = array();
		foreach($report_data as $row)
		{
			$row = $this->xss_clean($row);

			$labels[] = $row['name'];
			$series[] = $row['total'];
		}

		$data = array(
			'title' => $this->lang->line('reports_items_summary_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'chart_type' => 'reports/graphs/hbar',
			'labels_1' => $labels,
			'series_data_1' => $series,
			'summary_data_1' => $summary,
			'yaxis_title' => $this->lang->line('reports_items'),
			'xaxis_title' => $this->lang->line('reports_revenue'),
			'show_currency' => TRUE
		);

		$this->load->view('reports/graphical', $data);
	}

	//Graphical summary customers report
	public function graphical_summary_categories($start_date, $end_date, $sale_type, $location_id = 'all')
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type, 'location_id' => $location_id);

		$this->load->model('reports/Summary_categories');
		$model = $this->Summary_categories;

		$report_data = $model->getData($inputs);
		$summary = $this->xss_clean($model->getSummaryData($inputs));

		$labels = array();
		$series = array();
		foreach($report_data as $row)
		{
			$row = $this->xss_clean($row);

			$labels[] = $row['category'];
			$series[] = array('meta' => $row['category'] . ' ' . round($row['total'] / $summary['total'] * 100, 2) . '%', 'value' => $row['total']);
		}

		$data = array(
			'title' => $this->lang->line('reports_categories_summary_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'chart_type' => 'reports/graphs/pie',
			'labels_1' => $labels,
			'series_data_1' => $series,
			'summary_data_1' => $summary,
			'show_currency' => TRUE
		);

		$this->load->view('reports/graphical', $data);
	}

	//Graphical summary suppliers report
	public function graphical_summary_suppliers($start_date, $end_date, $sale_type, $location_id = 'all')
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type, 'location_id' => $location_id);

		$this->load->model('reports/Summary_suppliers');
		$model = $this->Summary_suppliers;

		$report_data = $model->getData($inputs);
		$summary = $this->xss_clean($model->getSummaryData($inputs));

		$labels = array();
		$series = array();
		foreach($report_data as $row)
		{
			$row = $this->xss_clean($row);

			$labels[] = $row['supplier'];
			$series[] = array('meta' => $row['supplier'] . ' ' . round($row['total'] / $summary['total'] * 100, 2) . '%', 'value' => $row['total']);
		}

		$data = array(
			'title' => $this->lang->line('reports_suppliers_summary_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'chart_type' => 'reports/graphs/pie',
			'labels_1' => $labels,
			'series_data_1' => $series,
			'summary_data_1' => $summary,
			'show_currency' => TRUE
		);

		$this->load->view('reports/graphical', $data);
	}

	//Graphical summary employees report
	public function graphical_summary_employees($start_date, $end_date, $sale_type, $location_id = 'all')
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type, 'location_id' => $location_id);

		$this->load->model('reports/Summary_employees');
		$model = $this->Summary_employees;

		$report_data = $model->getData($inputs);
		$summary = $this->xss_clean($model->getSummaryData($inputs));

		$labels = array();
		$series = array();
		foreach($report_data as $row)
		{
			$row = $this->xss_clean($row);

			$labels[] = $row['employee'];
			$series[] = array('meta' => $row['employee'] . ' ' . round($row['total'] / $summary['total'] * 100, 2) . '%', 'value' => $row['total']);
		}

		$data = array(
			'title' => $this->lang->line('reports_employees_summary_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'chart_type' => 'reports/graphs/pie',
			'labels_1' => $labels,
			'series_data_1' => $series,
			'summary_data_1' => $summary,
			'show_currency' => TRUE
		);

		$this->load->view('reports/graphical', $data);
	}

	//Graphical summary taxes report
	public function graphical_summary_taxes($start_date, $end_date, $sale_type, $location_id = 'all')
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type, 'location_id' => $location_id);

		$this->load->model('reports/Summary_taxes');
		$model = $this->Summary_taxes;

		$report_data = $model->getData($inputs);
		$summary = $this->xss_clean($model->getSummaryData($inputs));

		$labels = array();
		$series = array();
		foreach($report_data as $row)
		{
			$row = $this->xss_clean($row);

			$labels[] = $row['percent'];
			$series[] = array('meta' => $row['percent'] . ' ' . round($row['total'] / $summary['total'] * 100, 2) . '%', 'value' => $row['total']);
		}

		$data = array(
			'title' => $this->lang->line('reports_taxes_summary_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'chart_type' => 'reports/graphs/pie',
			'labels_1' => $labels,
			'series_data_1' => $series,
			'summary_data_1' => $summary,
			'show_currency' => TRUE
		);

		$this->load->view('reports/graphical', $data);
	}

	//Graphical summary sales taxes report
	public function graphical_summary_sales_taxes($start_date, $end_date, $sale_type, $location_id = 'all')
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type, 'location_id' => $location_id);

		$this->load->model('reports/Summary_sales_taxes');
		$model = $this->Summary_sales_taxes;

		$report_data = $model->getData($inputs);
		$summary = $this->xss_clean($model->getSummaryData($inputs));

		$labels = array();
		$series = array();
		foreach($report_data as $row)
		{
			$row = $this->xss_clean($row);

			$labels[] = $row['jurisdiction_name'];
			$series[] = array('meta' => $row['tax_rate'] . '%', 'value' => $row['tax']);
		}

		$data = array(
			'title' => $this->lang->line('reports_sales_taxes_summary_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'chart_type' => 'reports/graphs/pie',
			'labels_1' => $labels,
			'series_data_1' => $series,
			'summary_data_1' => $summary,
			'show_currency' => TRUE
		);

		$this->load->view('reports/graphical', $data);
	}

	//Graphical summary customers report
	public function graphical_summary_customers($start_date, $end_date, $sale_type, $location_id = 'all')
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type, 'location_id' => $location_id);

		$this->load->model('reports/Summary_customers');
		$model = $this->Summary_customers;

		$report_data = $model->getData($inputs);
		$summary = $this->xss_clean($model->getSummaryData($inputs));

		$labels = array();
		$series = array();
		foreach($report_data as $row)
		{
			$row = $this->xss_clean($row);

			$labels[] = $row['customer'];
			$series[] = $row['total'];
		}

		$data = array(
			'title' => $this->lang->line('reports_customers_summary_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'chart_type' => 'reports/graphs/hbar',
			'labels_1' => $labels,
			'series_data_1' => $series,
			'summary_data_1' => $summary,
			'yaxis_title' => $this->lang->line('reports_customers'),
			'xaxis_title' => $this->lang->line('reports_revenue'),
			'show_currency' => TRUE
		);

		$this->load->view('reports/graphical', $data);
	}

	//Graphical summary discounts report
	public function graphical_summary_discounts($start_date, $end_date, $sale_type, $location_id = 'all', $discount_type=0)
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type, 'location_id' => $location_id,'discount_type'=>$discount_type);

		$this->load->model('reports/Summary_discounts');
		$model = $this->Summary_discounts;

		$report_data = $model->getData($inputs);
		$summary = $this->xss_clean($model->getSummaryData($inputs));

		$labels = array();
		$series = array();
		foreach($report_data as $row)
		{
			$row = $this->xss_clean($row);

			$labels[] = $row['discount'];
			$series[] = $row['count'];
		}

		$data = array(
			'title' => $this->lang->line('reports_discounts_summary_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'chart_type' => 'reports/graphs/bar',
			'labels_1' => $labels,
			'series_data_1' => $series,
			'summary_data_1' => $summary,
			'yaxis_title' => $this->lang->line('reports_count'),
			'xaxis_title' => $this->lang->line('reports_discount'),
			'show_currency' => FALSE
		);

		$this->load->view('reports/graphical', $data);
	}

	//Graphical summary payments report
	public function graphical_summary_payments($start_date, $end_date, $sale_type, $location_id = 'all')
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type, 'location_id' => $location_id);

		$this->load->model('reports/Summary_payments');
		$model = $this->Summary_payments;

		$report_data = $model->getData($inputs);
		$summary = $this->xss_clean($model->getSummaryData($inputs));

		$labels = array();
		$series = array();
		foreach($report_data as $row)
		{
			$row = $this->xss_clean($row);

			if($row['trans_group'] == $this->lang->line('reports_trans_payments') && !empty($row['trans_amount']))
			{
				$labels[] = $row['trans_type'];
				$series[] = array('meta' => $row['trans_type'] . ' ' . round($row['trans_amount'] / $summary['total'] * 100, 2) . '%', 'value' => $row['trans_amount']);
			}
		}

		$data = array(
			'title' => $this->lang->line('reports_payments_summary_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'chart_type' => 'reports/graphs/pie',
			'labels_1' => $labels,
			'series_data_1' => $series,
			'summary_data_1' => $summary,
			'show_currency' => TRUE
		);

		$this->load->view('reports/graphical', $data);
	}

	public function specific_customer_input()
	{
		$data = array();
		$data['specific_input_name'] = $this->lang->line('reports_customer');
		$customers = array();
		foreach($this->Customer->get_all()->result() as $customer)
		{
			if(isset($customer->company_name))
			{
				$customers[$customer->person_id] = $this->xss_clean($customer->first_name . ' ' . $customer->last_name. ' ' . ' [ '.$customer->company_name.' ] ');
			}
			else
			{
				$customers[$customer->person_id] = $this->xss_clean($customer->first_name . ' ' . $customer->last_name);
			}
		}
		$data['specific_input_data'] = $customers;
		$data['sale_type_options'] = $this->get_sale_type_options();

		$data['payment_type'] = $this->get_payment_type();
		$this->load->view('reports/specific_customer_input', $data);
	}

	public function get_payment_type()
	{
			$payment_type = array( 'all' => $this->lang->line('common_none_selected_text'),
					'cash' => $this->lang->line('sales_cash'),
					'due' => $this->lang->line('sales_due'),
					'check' => $this->lang->line('sales_check'),
					'credit' => $this->lang->line('sales_credit'),
					'debit' => $this->lang->line('sales_debit'),
					'invoices' => $this->lang->line('sales_invoice'));
			return $payment_type;
	}

	public function specific_customer($start_date, $end_date, $customer_id, $sale_type, $payment_type)
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'customer_id' => $customer_id, 'sale_type' => $sale_type, 'payment_type' => $payment_type);

		$this->load->model('reports/Specific_customer');
		$model = $this->Specific_customer;

		$model->create($inputs);

		$headers = $this->xss_clean($model->getDataColumns());
		$report_data = $model->getData($inputs);

		$summary_data = array();
		$details_data = array();
		$details_data_rewards = array();

		foreach($report_data['summary'] as $key => $row)
		{
			if($row['sale_status'] == CANCELED)
			{
				$button_key = 'data-btn-restore';
				$button_label = $this->lang->line('common_restore');
			}
			else
			{
				$button_key = 'data-btn-delete';
				$button_label = $this->lang->line('common_delete');
			}

			$summary_data[] = $this->xss_clean(array(
				'id' => $row['sale_id'],
				'type_code' => $row['type_code'],
				'sale_date' => to_date(strtotime($row['sale_date'])),
				'quantity' => to_quantity_decimals($row['items_purchased']),
				'employee_name' => $row['employee_name'],
				'subtotal' => to_currency($row['subtotal']),
				'tax' => to_currency_tax($row['tax']),
				'total' => to_currency($row['total']),
				'cost' => to_currency($row['cost']),
				'profit' => to_currency($row['profit']),
				'payment_type' => $row['payment_type'],
				'comment' => $row['comment'],
				'edit' => anchor('sales/edit/'. $row['sale_id'], '<span class="glyphicon glyphicon-edit"></span>',
					array('class'=>'modal-dlg print_hide', $button_key => $button_label, 'data-btn-submit' => $this->lang->line('common_submit'), 'title' => $this->lang->line('sales_update')))
			));

			foreach($report_data['details'][$key] as $drow)
			{
				$details_data[$row['sale_id']][] = $this->xss_clean(array(
					$drow['name'],
					$drow['category'],
					$drow['item_number'],
					$drow['description'],
					to_quantity_decimals($drow['quantity_purchased']),
					to_currency($drow['subtotal']),
					to_currency_tax($drow['tax']),
					to_currency($drow['total']),
					to_currency($drow['cost']),
					to_currency($drow['profit']),
					($drow['discount_type'] == PERCENT)? $drow['discount'].'%':to_currency($drow['discount'])
				));
			}

			if(isset($report_data['rewards'][$key]))
			{
				foreach($report_data['rewards'][$key] as $drow)
				{
					$details_data_rewards[$row['sale_id']][] = $this->xss_clean(array($drow['used'], $drow['earned']));
				}
			}
		}

		$customer_info = $this->Customer->get_info($customer_id);
		if(!empty($customer_info->company_name))
		{
			$customer_name ='[ '.$customer_info->company_name.' ]';
		}
		else
		{
			$customer_name = $customer_info->company_name;
		}

		$data = array(
			'title' => $this->xss_clean($customer_info->first_name . ' ' . $customer_info->last_name . ' ' . $this->lang->line('reports_report')),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'headers' => $headers,
			'editable' => 'sales',
			'summary_data' => $summary_data,
			'details_data' => $details_data,
			'details_data_rewards' => $details_data_rewards,
			'overall_summary_data' => $this->xss_clean($model->getSummaryData($inputs)),
			'customer_phone' => $customer_info->phone_number,
			'customer_name' => trim($customer_info->first_name . ' ' . $customer_info->last_name)
		);

		$this->load->view('reports/tabular_details', $data);
	}

  public function specific_customer_statement($start_date, $end_date, $customer_id, $sale_type, $payment_type)
  {
    $inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'customer_id' => $customer_id, 'sale_type' => $sale_type, 'payment_type' => $payment_type);

		$this->load->model('reports/Specific_customer');
		$model = $this->Specific_customer;

		$model->create($inputs);

		$report_data = $model->getData($inputs);

    $customer_info = $this->Customer->get_info($customer_id);

    $previous_balance = 0;
    
    if($customer_info->init_balance){
      $previous_balance += $customer_info->init_balance;
    }
    $previous_balance += $model->getOutstanding($inputs);

    $sales_data = [];
    $sales_total = ['previous_balance' => 0, 'quantity' => 0, 'sales_total' => 0, 'cash_payment' => 0, 'due_payment' => 0];
    
    foreach($report_data['summary'] as $key => $row)
		{
      $sale_items = [];
			foreach($report_data['details'][$key] as $drow)
			{
				$sale_items[] = [
					'name'         => $drow['name'],
					'category'     => $drow['category'],
					'item_number'  => $drow['item_number'],
					'description'  => $drow['description'],
					'price'        => to_currency($drow['item_unit_price']),
					'quantity'     => to_quantity_decimals($drow['quantity_purchased']),
					'total'        => to_currency($drow['total']),
					'discount'     => ($drow['discount_type'] == PERCENT) ? $drow['discount'].'%' : to_currency($drow['discount'])
        ];
      }
      $due = $row['sale_payment_amount'] - $row['sale_cash_amount'];
      $sales_data[] = [
				'id'            => $row['sale_id'],
				'type_code'     => $row['type_code'],
				'sale_date'     => to_date(strtotime($row['sale_date'])),
				'quantity'      => to_quantity_decimals($row['items_purchased']),
				'total'         => to_currency($row['total']),
				'cash_payment'  => $row['sale_cash_amount'] > 0 ? to_currency($row['sale_cash_amount']) : '',
				'due_payment'   => $due > 0 ? to_currency($due) : '',
        'comment'       => $row['comment'],
        'payment_detail'  => $row['payment_detail'],
        'items'         => $sale_items
      ];
      $sales_total['quantity'] += $row['items_purchased'];
      $sales_total['sales_total'] += $row['total'];
      if($row['sale_cash_amount'] > 0){
        $sales_total['cash_payment'] += $row['sale_cash_amount'];
      }
      if($due > 0){
        $sales_total['due_payment'] += $due;
      }
    }
    $sales_total['previous_balance'] = $previous_balance ? to_currency($previous_balance) : '';
    $sales_total['quantity'] = to_quantity_decimals($sales_total['quantity']);
    $sales_total['sales_total'] = to_currency($sales_total['sales_total']);
    $sales_total['cash_payment'] = $sales_total['cash_payment'] ? to_currency($sales_total['cash_payment']) : '';
    $sales_total['due_payment'] = $sales_total['due_payment'] ? to_currency(($previous_balance ?: 0) + $sales_total['due_payment']) : '';

		$data = array(
			'title'                 => $customer_info->first_name . ' ' . $customer_info->last_name . ' ' . $this->lang->line('reports_report'),
			'subtitle'              => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
      'sales_data'            => $sales_data,
      'sales_total'           => $sales_total,
			'customer_phone'        => $customer_info->phone_number,
			'customer_name'         => trim($customer_info->first_name . ' ' . $customer_info->last_name),
    );

		$this->load->view('reports/customer_details', $data);
  }

	public function customer_ledger($start_date, $end_date, $customer_id)
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'customer_id' => $customer_id, 'sale_type' => 'complete', 'payment_type' => 'all');

		// widen to full days when datetime-range mode is configured
		if(!empty($this->config->item('date_or_time_format')))
		{
			$inputs['start_date'] = $start_date . ' 00:00:00';
			$inputs['end_date'] = $end_date . ' 23:59:59';
		}

		$this->load->model('reports/Ledger_customer');
		$model = $this->Ledger_customer;

		$model->create($inputs);

		$customer_info = $this->Customer->get_info($customer_id);
		$init_balance = $customer_info->init_balance ? floatval($customer_info->init_balance) : 0.0;
		$opening_balance = $init_balance + $model->getOpeningBalance($customer_id, $start_date);

		$sale_rows = $model->getSaleRows($inputs);
		$payment_rows = $model->getPaymentRows($customer_id, $start_date, $end_date);

		$entries = array();

		foreach($sale_rows['summary'] as $row)
		{
			$total = floatval($row['total']);
			$items = array();
			foreach($sale_rows['details'][$row['sale_id']] as $drow)
			{
				$items[] = array(
					'name' => $drow['name'],
					'price' => $drow['item_unit_price'],
					'quantity' => $drow['quantity_purchased'],
					'total' => $drow['total']
				);
			}
			$entries[] = array(
				'timestamp' => strtotime($row['sale_time']),
				'seq' => 'S' . $row['sale_id'],
				'date' => to_date(strtotime($row['sale_time'])),
				'voucher' => !empty($row['invoice_number']) ? $row['invoice_number'] : 'POS ' . $row['sale_id'],
				'kind' => $total < 0 ? 'return' : 'invoice',
				'description' => $row['comment'],
				'items' => $items,
				'debit' => $total >= 0 ? $total : 0,
				'credit' => $total < 0 ? -$total : 0
			);
		}

		foreach($payment_rows as $row)
		{
			$amount = floatval($row['payment_amount']) - floatval($row['cash_refund']);
			$against = !empty($row['invoice_number']) ? $row['invoice_number'] : 'POS ' . $row['sale_id'];
			$description = 'Payment: ' . $row['payment_type'] . (!empty($row['reference_code']) ? ' ' . $row['reference_code'] : '') . ' (against ' . $against . ')';
			$entries[] = array(
				'timestamp' => strtotime($row['payment_time']),
				'seq' => 'P' . $row['payment_id'],
				'date' => to_date(strtotime($row['payment_time'])),
				'voucher' => 'PAY-' . $row['payment_id'],
				'kind' => $amount >= 0 ? 'payment' : 'charge',
				'description' => $description,
				'items' => array(),
				'debit' => $amount < 0 ? -$amount : 0,
				'credit' => $amount >= 0 ? $amount : 0
			);
		}

		usort($entries, function($a, $b)
		{
			if($a['timestamp'] == $b['timestamp'])
			{
				return strcmp($a['seq'], $b['seq']);
			}
			return ($a['timestamp'] < $b['timestamp']) ? -1 : 1;
		});

		$balance = $opening_balance;
		foreach($entries as $key => $entry)
		{
			$balance += $entry['debit'] - $entry['credit'];
			$entries[$key]['balance'] = $balance;
		}

		$aging = $this->compute_aging($model->getDebitsForAging($customer_id, $end_date), $model->getCreditsTotal($customer_id, $end_date), $end_date, $init_balance);

		$data = array(
			'ledger_type' => 'customer',
			'title' => 'Customer Statement',
			'start_date' => $start_date,
			'end_date' => $end_date,
			'person_id' => $customer_id,
			'person_name' => trim($customer_info->first_name . ' ' . $customer_info->last_name),
			'person_company' => $customer_info->company_name,
			'person_phone' => $customer_info->phone_number,
			'person_email' => $customer_info->email,
			'person_address' => trim(implode(' , ', array_filter(array($customer_info->address_1, $customer_info->address_2, $customer_info->city, $customer_info->state, $customer_info->zip, $customer_info->country)))),
			'opening_balance' => $opening_balance,
			'entries' => $entries,
			'closing_balance' => $balance,
			'aging' => $aging
		);

		$this->load->view('reports/ledger', $data);
	}

	public function supplier_ledger($start_date, $end_date, $supplier_id)
	{
		$this->load->model('reports/Ledger_supplier');
		$model = $this->Ledger_supplier;

		$supplier_info = $this->Supplier->get_info($supplier_id);
		$init_balance = $supplier_info->init_balance ? floatval($supplier_info->init_balance) : 0.0;
		$opening_balance = $init_balance + $model->getOpeningBalance($supplier_id, $start_date);

		$receiving_rows = $model->getReceivingRows($supplier_id, $start_date, $end_date);
		$payment_rows = $model->getPaymentRows($supplier_id, $start_date, $end_date);

		$entries = array();

		foreach($receiving_rows['summary'] as $row)
		{
			$total = floatval($row['total']);
			$items = array();
			foreach($receiving_rows['details'][$row['receiving_id']] as $drow)
			{
				$items[] = array(
					'name' => $drow['name'],
					'price' => $drow['item_unit_price'],
					'quantity' => $drow['quantity'],
					'total' => $drow['total']
				);
			}
			$entries[] = array(
				'timestamp' => strtotime($row['receiving_time']),
				'seq' => 'R' . $row['receiving_id'],
				'date' => to_date(strtotime($row['receiving_time'])),
				'voucher' => 'RECV ' . $row['receiving_id'] . (!empty($row['reference']) ? ' / ' . $row['reference'] : ''),
				'kind' => $total < 0 ? 'return' : 'invoice',
				'description' => $row['comment'],
				'items' => $items,
				'debit' => $total >= 0 ? $total : 0,
				'credit' => $total < 0 ? -$total : 0
			);
		}

		foreach($payment_rows as $row)
		{
			$amount = floatval($row['amount_tendered']);
			$description = 'Payment' . (!empty($row['reference']) ? ': ' . $row['reference'] : '') . (!empty($row['comments']) ? ' - ' . $row['comments'] : '');
			if($row['receiving_id'] > 0)
			{
				$description .= ' (against RECV ' . $row['receiving_id'] . ')';
			}
			$entries[] = array(
				'timestamp' => strtotime($row['payment_date']),
				'seq' => 'P' . $row['supplier_payment_id'],
				'date' => to_date(strtotime($row['payment_date'])),
				'voucher' => 'SPAY-' . $row['supplier_payment_id'],
				'kind' => $amount >= 0 ? 'payment' : 'charge',
				'description' => $description,
				'items' => array(),
				'debit' => $amount < 0 ? -$amount : 0,
				'credit' => $amount >= 0 ? $amount : 0
			);
		}

		usort($entries, function($a, $b)
		{
			if($a['timestamp'] == $b['timestamp'])
			{
				return strcmp($a['seq'], $b['seq']);
			}
			return ($a['timestamp'] < $b['timestamp']) ? -1 : 1;
		});

		$balance = $opening_balance;
		foreach($entries as $key => $entry)
		{
			$balance += $entry['debit'] - $entry['credit'];
			$entries[$key]['balance'] = $balance;
		}

		$aging = $this->compute_aging($model->getDebitsForAging($supplier_id, $end_date), $model->getCreditsTotal($supplier_id, $end_date), $end_date, $init_balance);

		$data = array(
			'ledger_type' => 'supplier',
			'title' => 'Supplier Statement',
			'start_date' => $start_date,
			'end_date' => $end_date,
			'person_id' => $supplier_id,
			'person_name' => trim($supplier_info->first_name . ' ' . $supplier_info->last_name),
			'person_company' => $supplier_info->company_name,
			'person_phone' => $supplier_info->phone_number,
			'person_email' => $supplier_info->email,
			'person_address' => trim(implode(' , ', array_filter(array($supplier_info->address_1, $supplier_info->address_2, $supplier_info->city, $supplier_info->state, $supplier_info->zip, $supplier_info->country)))),
			'opening_balance' => $opening_balance,
			'entries' => $entries,
			'closing_balance' => $balance,
			'aging' => $aging
		);

		$this->load->view('reports/ledger', $data);
	}

	/**
	 * FIFO aging: all credits (payments + returns), oldest debits first;
	 * unpaid remainders bucketed by transaction age relative to $end_date.
	 * Bucket sums always equal the closing balance.
	 */
	private function compute_aging($debits, $credits_total, $end_date, $init_balance)
	{
		$buckets = array('current' => 0, 'b1_30' => 0, 'b31_60' => 0, 'b60_90' => 0, 'over_90' => 0);
		$pool = $credits_total;
		$rows = array();

		if($init_balance > 0)
		{
			// the starting balance is the oldest receivable
			$rows[] = array('tdate' => '1970-01-01', 'amount' => $init_balance);
		}
		elseif($init_balance < 0)
		{
			$pool += -$init_balance;
		}

		foreach($debits as $debit)
		{
			if($debit['amount'] < 0)
			{
				// returns act as additional credit
				$pool += -$debit['amount'];
			}
			else
			{
				$rows[] = $debit;
			}
		}

		$end_ts = strtotime($end_date);
		foreach($rows as $row)
		{
			$remaining = floatval($row['amount']);
			if($pool > 0)
			{
				$applied = min($pool, $remaining);
				$pool -= $applied;
				$remaining -= $applied;
			}
			if($remaining <= 0)
			{
				continue;
			}
			$days = floor(($end_ts - strtotime($row['tdate'])) / 86400);
			if($days <= 30)
			{
				$buckets['current'] += $remaining;
			}
			elseif($days <= 60)
			{
				$buckets['b1_30'] += $remaining;
			}
			elseif($days <= 90)
			{
				$buckets['b31_60'] += $remaining;
			}
			elseif($days <= 120)
			{
				$buckets['b60_90'] += $remaining;
			}
			else
			{
				$buckets['over_90'] += $remaining;
			}
		}

		if($pool > 0)
		{
			// overpayment shows as negative in the current bucket
			$buckets['current'] -= $pool;
		}

		$buckets['amount_due'] = $buckets['current'] + $buckets['b1_30'] + $buckets['b31_60'] + $buckets['b60_90'] + $buckets['over_90'];

		return $buckets;
	}

	public function specific_employee_input()
	{
		$data = array();
		$data['specific_input_name'] = $this->lang->line('reports_employee');

		$employees = array();
		foreach($this->Employee->get_all()->result() as $employee)
		{
			$employees[$employee->person_id] = $this->xss_clean($employee->first_name . ' ' . $employee->last_name);
		}
		$data['specific_input_data'] = $employees;
		$data['sale_type_options'] = $this->get_sale_type_options();

		$this->load->view('reports/specific_input', $data);
	}

	public function specific_employee($start_date, $end_date, $employee_id, $sale_type)
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'employee_id' => $employee_id, 'sale_type' => $sale_type);

		$this->load->model('reports/Specific_employee');
		$model = $this->Specific_employee;

		$model->create($inputs);

		$headers = $this->xss_clean($model->getDataColumns());
		$report_data = $model->getData($inputs);

		$summary_data = array();
		$details_data = array();
		$details_data_rewards = array();

		foreach($report_data['summary'] as $key => $row)
		{
			if($row['sale_status'] == CANCELED)
			{
				$button_key = 'data-btn-restore';
				$button_label = $this->lang->line('common_restore');
			}
			else
			{
				$button_key = 'data-btn-delete';
				$button_label = $this->lang->line('common_delete');
			}

			$summary_data[] = $this->xss_clean(array(
				'id' => $row['sale_id'],
				'type_code' => $row['type_code'],
				'sale_date' => to_date(strtotime($row['sale_date'])),
				'quantity' => to_quantity_decimals($row['items_purchased']),
				'customer_name' => $row['customer_name'],
				'subtotal' => to_currency($row['subtotal']),
				'tax' => to_currency_tax($row['tax']),
				'total' => to_currency($row['total']),
				'cost' => to_currency($row['cost']),
				'profit' => to_currency($row['profit']),
				'payment_type' => $row['payment_type'],
				'comment' => $row['comment'],
				'edit' => anchor('sales/edit/'. $row['sale_id'], '<span class="glyphicon glyphicon-edit"></span>',
					array('class'=>'modal-dlg print_hide', $button_key => $button_label, 'data-btn-submit' => $this->lang->line('common_submit'), 'title' => $this->lang->line('sales_update')))
			));

			foreach($report_data['details'][$key] as $drow)
			{
				$details_data[$row['sale_id']][] = $this->xss_clean(array(
					$drow['name'],
					$drow['category'],
					$drow['item_number'],
					$drow['description'],
					to_quantity_decimals($drow['quantity_purchased']),
					to_currency($drow['subtotal']),
					to_currency_tax($drow['tax']),
					to_currency($drow['total']),
					to_currency($drow['cost']),
					to_currency($drow['profit']),
					($drow['discount_type'] == PERCENT)? $drow['discount'].'%':to_currency($drow['discount'])
				));
			}

			if(isset($report_data['rewards'][$key]))
			{
				foreach($report_data['rewards'][$key] as $drow)
				{
					$details_data_rewards[$row['sale_id']][] = $this->xss_clean(array($drow['used'], $drow['earned']));
				}
			}
		}

		$employee_info = $this->Employee->get_info($employee_id);
		$data = array(
			'title' => $this->xss_clean($employee_info->first_name . ' ' . $employee_info->last_name . ' ' . $this->lang->line('reports_report')),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'headers' => $headers,
			'editable' => 'sales',
			'summary_data' => $summary_data,
			'details_data' => $details_data,
			'details_data_rewards' => $details_data_rewards,
			'overall_summary_data' => $this->xss_clean($model->getSummaryData($inputs))
		);

		$this->load->view('reports/tabular_details', $data);
	}

	public function specific_discount_input()
	{
		$data = array();
		$data['specific_input_name'] = $this->lang->line('reports_discount');

		$discounts = array();
		for($i = 0; $i <= 100; $i += 10)
		{
			$discounts[$i] = $i . '%';
		}
		$data['specific_input_data'] = $discounts;
		$data['discount_type_options'] = array(
			'0' => $this->lang->line('reports_discount_percent'),
			'1'=> $this->lang->line('reports_discount_fixed'));
		$data['sale_type_options'] = $this->get_sale_type_options();

		$data = $this->xss_clean($data);

		$this->load->view('reports/specific_input', $data);
	}

	public function specific_discount($start_date, $end_date, $discount, $sale_type, $discount_type)
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'discount' => $discount, 'sale_type' => $sale_type, 'discount_type' => $discount_type);

		$this->load->model('reports/Specific_discount');
		$model = $this->Specific_discount;

		$model->create($inputs);

		$headers = $this->xss_clean($model->getDataColumns());
		$report_data = $model->getData($inputs);

		$summary_data = array();
		$details_data = array();
		$details_data_rewards = array();

		foreach($report_data['summary'] as $key => $row)
		{
			if($row['sale_status'] == CANCELED)
			{
				$button_key = 'data-btn-restore';
				$button_label = $this->lang->line('common_restore');
			}
			else
			{
				$button_key = 'data-btn-delete';
				$button_label = $this->lang->line('common_delete');
			}

			$summary_data[] = $this->xss_clean(array(
				'id' => $row['sale_id'],
				'type_code' => $row['type_code'],
				'sale_date' => to_date(strtotime($row['sale_date'])),
				'quantity' => to_quantity_decimals($row['items_purchased']),
				'employee_name' => $row['employee_name'],
				'customer_name' => $row['customer_name'],
				'subtotal' => to_currency($row['subtotal']),
				'tax' => to_currency_tax($row['tax']),
				'total' => to_currency($row['total']),
				'cost' => to_currency($row['cost']),
				'profit' => to_currency($row['profit']),
				'payment_type' => $row['payment_type'],
				'comment' => $row['comment'],
				'edit' => anchor('sales/edit/'. $row['sale_id'], '<span class="glyphicon glyphicon-edit"></span>',
					array('class'=>'modal-dlg print_hide', $button_key => $button_label, 'data-btn-submit' => $this->lang->line('common_submit'), 'title' => $this->lang->line('sales_update')))
			));

			foreach($report_data['details'][$key] as $drow)
			{
				$details_data[$row['sale_id']][] = $this->xss_clean(array(
					$drow['name'],
					$drow['category'],
					$drow['item_number'],
					$drow['description'],
					to_quantity_decimals($drow['quantity_purchased']),
					to_currency($drow['subtotal']),
					to_currency_tax($drow['tax']),
					to_currency($drow['total']),
					to_currency($drow['cost']),
					to_currency($drow['profit']),
					($drow['discount_type'] == PERCENT)? $drow['discount'].'%':to_currency($drow['discount'])
				));
			}

			if(isset($report_data['rewards'][$key]))
			{
				foreach($report_data['rewards'][$key] as $drow)
				{
					$details_data_rewards[$row['sale_id']][] = $this->xss_clean(array($drow['used'], $drow['earned']));
				}
			}
		}

		$data = array(
			'title' => $discount . '% ' . $this->lang->line('reports_discount') . ' ' . $this->lang->line('reports_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'headers' => $headers,
			'summary_data' => $summary_data,
			'details_data' => $details_data,
			'details_data_rewards' => $details_data_rewards,
			'overall_summary_data' => $this->xss_clean($model->getSummaryData($inputs))
		);

		$this->load->view('reports/tabular_details', $data);
	}

	public function get_detailed_sales_row($sale_id)
	{
		$inputs = array('sale_id' => $sale_id);

		$this->load->model('reports/Detailed_sales');
		$model = $this->Detailed_sales;

		$model->create($inputs);

		$report_data = $model->getDataBySaleId($sale_id);

		if($report_data['sale_status'] == CANCELED)
		{
			$button_key = 'data-btn-restore';
			$button_label = $this->lang->line('common_restore');
		}
		else
		{
			$button_key = 'data-btn-delete';
			$button_label = $this->lang->line('common_delete');
		}

		$summary_data = $this->xss_clean(array(
			'sale_id' => $report_data['sale_id'],
			'sale_date' => to_date(strtotime($report_data['sale_date'])),
			'quantity' => to_quantity_decimals($report_data['items_purchased']),
			'employee_name' => $report_data['employee_name'],
			'customer_name' => $report_data['customer_name'],
			'subtotal' => to_currency($report_data['subtotal']),
			'tax' => to_currency_tax($report_data['tax']),
			'total' => to_currency($report_data['total']),
			'cost' => to_currency($report_data['cost']),
			'profit' => to_currency($report_data['profit']),
			'payment_type' => $report_data['payment_type'],
			'comment' => $report_data['comment'],
			'edit' => anchor('sales/edit/'. $report_data['sale_id'], '<span class="glyphicon glyphicon-edit"></span>',
				array('class'=>'modal-dlg print_hide', $button_key => $button_label, 'data-btn-submit' => $this->lang->line('common_submit'), 'title' => $this->lang->line('sales_update')))
		));

		echo json_encode(array($sale_id => $summary_data));
	}

	public function specific_supplier_input()
	{
		$data = array();
		$data['specific_input_name'] = $this->lang->line('reports_supplier');

		$supplier = array();
		foreach($this->Supplier->get_all()->result() as $supplier)
		{
			$suppliers[$supplier->person_id] = $this->xss_clean($supplier->company_name . ' (' . $supplier->first_name . ' ' . $supplier->last_name . ')');
		}
		$data['specific_input_data'] = $suppliers;
		$data['sale_type_options'] = $this->get_sale_type_options();

		$this->load->view('reports/specific_input', $data);
	}

	public function specific_supplier($start_date, $end_date, $supplier_id, $sale_type)
	{
		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'supplier_id' => $supplier_id, 'sale_type' => $sale_type);

		$this->load->model('reports/Specific_supplier');
		$model = $this->Specific_supplier;

		$model->create($inputs);

		$report_data = $model->getData($inputs);

		$tabular_data = array();
		foreach($report_data as $row)
		{
			$tabular_data[] = $this->xss_clean(array(
				'id' => $row['sale_id'],
				'type_code' => $row['type_code'],
				'sale_date' => to_date(strtotime($row['sale_date'])),
				'name' => $row['name'],
				'category' => $row['category'],
				'item_number' => $row['item_number'],
				'quantity' => to_quantity_decimals($row['items_purchased']),
				'subtotal' => to_currency($row['subtotal']),
				'tax' => to_currency_tax($row['tax']),
				'total' => to_currency($row['total']),
				'cost' => to_currency($row['cost']),
				'profit' => to_currency($row['profit']),
				'discount' => ($row['discount_type'] == PERCENT)? $row['discount'].'%':to_currency($row['discount'])				
			));
		}

		$supplier_info = $this->Supplier->get_info($supplier_id);
		$data = array(
			'title' => $this->xss_clean($supplier_info->company_name . ' (' . $supplier_info->first_name . ' ' . $supplier_info->last_name . ') ' . $this->lang->line('reports_report')),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'headers' => $this->xss_clean($model->getDataColumns()),
			'data' => $tabular_data,
			'summary_data' => $this->xss_clean($model->getSummaryData($inputs))
		);

		$this->load->view('reports/tabular', $data);
	}

  public function specific_supplier_statement($start_date, $end_date, $supplier_id, $sale_type)
  {
    $inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'supplier_id' => $supplier_id, 'sale_type' => $sale_type);

		$this->load->model('reports/Specific_supplier');
		$model = $this->Specific_supplier;

    $supplier_info = $this->Supplier->get_info($supplier_id);

    $previous_balance = 0;
    
    if($supplier_info->init_balance){
      $previous_balance += $supplier_info->init_balance;
    }
    $previous_balance += $model->getOutstanding($inputs);

    $report_data = [];
    $report_total = ['previous_balance' => 0, 'quantity' => 0, 'sales_total' => 0, 'cash_payment' => 0, 'due_payment' => 0];
    
    foreach($model->getReceivingData($inputs) as $row)
		{
      $row_items = [];
			foreach($row->items as $item)
			{
				$row_items[] = [
					'name'         => $item->name,
					'category'     => $item->category,
					'item_number'  => $item->item_number,
					'description'  => $item->description,
					'price'        => to_currency($item->item_unit_price),
					'quantity'     => to_quantity_decimals($item->quantity_purchased),
					'total'        => to_currency($item->line_total),
					'discount'     => $item->discount_type == PERCENT ? ($item->discount.'%') : to_currency($item->discount)
        ];
      }
      $due = $row->total_amount - $row->total_payment;
      $report_data[] = [
        'is_payment'    => intval($row->receiving_id) == FALSE,
				'id'            => $row->receiving_id,
				'sale_date'     => to_date(strtotime($row->receiving_time)),
				'quantity'      => to_quantity_decimals($row->total_quantity),
				'total'         => to_currency($row->total_amount),
				'cash_payment'  => $row->total_payment > 0 ? to_currency($row->total_payment) : '',
				'due_payment'   => $due > 0 ? to_currency($due) : '',
        'comment'       => $row->comment,
        'reference'     => $row->reference,
        'payment_type'  => $row->payment_type,
        'items'         => $row_items
      ];
      $report_total['quantity'] += $row->total_quantity;
      $report_total['sales_total'] += $row->total_amount;
      $report_total['cash_payment'] += $row->total_payment;
      $report_total['due_payment'] += $due;
    }
    $report_total['previous_balance'] = $previous_balance ? to_currency($previous_balance) : '';
    $report_total['quantity'] = to_quantity_decimals($report_total['quantity']);
    $report_total['sales_total'] = to_currency($report_total['sales_total']);
    $report_total['cash_payment'] = $report_total['cash_payment'] ? to_currency($report_total['cash_payment']) : '';
    $report_total['due_payment'] = $report_total['due_payment'] ? to_currency(($previous_balance ?: 0) + $report_total['due_payment']) : '';

		$data = array(
			'title'                 => $supplier_info->first_name . ' ' . $supplier_info->last_name . ' ' . $this->lang->line('reports_report'),
			'subtitle'              => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
      'report_data'           => $report_data,
      'report_total'          => $report_total,
    );

		$this->load->view('reports/supplier_details', $data);
  }

	public function get_sale_type_options()
	{
		$sale_type_options = array();
		$sale_type_options['complete'] = $this->lang->line('reports_complete');
		$sale_type_options['sales'] = $this->lang->line('reports_completed_sales');
		if($this->config->item('invoice_enable') == '1')
		{
			$sale_type_options['quotes'] = $this->lang->line('reports_quotes');
			if($this->config->item('work_order_enable') == '1')
			{
				$sale_type_options['work_orders'] = $this->lang->line('reports_work_orders');
			}
		}
		$sale_type_options['canceled'] = $this->lang->line('reports_canceled');
		$sale_type_options['returns'] = $this->lang->line('reports_returns');
		return $sale_type_options;
	}

	public function detailed_sales($start_date, $end_date, $sale_type, $location_id = 'all')
	{
		$definition_names = $this->Attribute->get_definitions_by_flags(Attribute::SHOW_IN_SALES);

		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'sale_type' => $sale_type, 'location_id' => $location_id, 'definition_ids' => array_keys($definition_names));

		$this->load->model('reports/Detailed_sales');
		$model = $this->Detailed_sales;

		$model->create($inputs);

		$columns = $model->getDataColumns();
		$columns['details'] = array_merge($columns['details'], $definition_names);

		$headers = $this->xss_clean($columns);

		$report_data = $model->getData($inputs);

		$summary_data = array();
		$details_data = array();
		$details_data_rewards = array();

		$show_locations = $this->xss_clean($this->Stock_location->multiple_locations());

		foreach($report_data['summary'] as $key => $row)
		{
			if($row['sale_status'] == CANCELED)
			{
				$button_key = 'data-btn-restore';
				$button_label = $this->lang->line('common_restore');
			}
			else
			{
				$button_key = 'data-btn-delete';
				$button_label = $this->lang->line('common_delete');
			}

			$summary_data[] = $this->xss_clean(array(
				'id' => $row['sale_id'],
				'type_code' => $row['type_code'],
				'sale_date' => to_date(strtotime($row['sale_date'])),
				'quantity' => to_quantity_decimals($row['items_purchased']),
				'employee_name' => $row['employee_name'],
				'customer_name' => $row['customer_name'],
				'subtotal' => to_currency($row['subtotal']),
				'tax' => to_currency_tax($row['tax']),
				'total' => to_currency($row['total']),
				'cost' => to_currency($row['cost']),
				'profit' => to_currency($row['profit']),
				'payment_type' => $row['payment_type'],
				'comment' => $row['comment'],
				'edit' => anchor('sales/edit/'.$row['sale_id'], '<span class="glyphicon glyphicon-edit"></span>',
					array('class' => 'modal-dlg print_hide', $button_key => $button_label, 'data-btn-submit' => $this->lang->line('common_submit'), 'title' => $this->lang->line('sales_update')))
			));

			foreach($report_data['details'][$key] as $drow)
			{
				$quantity_purchased = to_quantity_decimals($drow['quantity_purchased']);
				if($show_locations)
				{
					$quantity_purchased .= ' [' . $this->Stock_location->get_location_name($drow['item_location']) . ']';
				}

				$attribute_values = expand_attribute_values($definition_names, $drow);

				$details_data[$row['sale_id']][] = $this->xss_clean(array_merge(array(
					$drow['name'],
					$drow['category'],
					$drow['item_number'],
					$drow['description'],
					$quantity_purchased,
					to_currency($drow['subtotal']),
					to_currency_tax($drow['tax']),
					to_currency($drow['total']),
					to_currency($drow['cost']),
					to_currency($drow['profit']),
					($drow['discount_type'] == PERCENT)? $drow['discount'].'%':to_currency($drow['discount'])), $attribute_values));
			}

			if(isset($report_data['rewards'][$key]))
			{
				foreach($report_data['rewards'][$key] as $drow)
				{
					$details_data_rewards[$row['sale_id']][] = $this->xss_clean(array($drow['used'], $drow['earned']));
				}
			}
		}

		$data = array(
			'title' => $this->lang->line('reports_detailed_sales_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'headers' => $headers,
			'editable' => 'sales',
			'summary_data' => $summary_data,
			'details_data' => $details_data,
			'details_data_rewards' => $details_data_rewards,
			'overall_summary_data' => $this->xss_clean($model->getSummaryData($inputs))
		);
		$this->load->view('reports/tabular_details', $data);
	}

	public function get_detailed_receivings_row($receiving_id)
	{
		$inputs = array('receiving_id' => $receiving_id);

		$this->load->model('reports/Detailed_receivings');
		$model = $this->Detailed_receivings;

		$model->create($inputs);

		$report_data = $model->getDataByReceivingId($receiving_id);

		$summary_data = $this->xss_clean(array(
			'receiving_id' => $report_data['receiving_id'],
			'receiving_date' => to_date(strtotime($report_data['receiving_date'])),
			'quantity' => to_quantity_decimals($report_data['items_purchased']),
			'employee_name' => $report_data['employee_name'],
			'supplier_name' => $report_data['supplier_name'],
			'total' => to_currency($report_data['total']),
			'payment_type' => $report_data['payment_type'],
			'reference' => $report_data['reference'],
			'comment' => $report_data['comment'],
			'edit' => anchor('receivings/edit/'. $report_data['receiving_id'], '<span class="glyphicon glyphicon-edit"></span>',
				array('class'=>'modal-dlg print_hide', 'data-btn-submit' => $this->lang->line('common_submit'), 'data-btn-delete' => $this->lang->line('common_delete'), 'title' => $this->lang->line('receivings_update'))
			)
		));

		echo json_encode(array($receiving_id => $summary_data));
	}

	public function detailed_receivings($start_date, $end_date, $receiving_type, $location_id = 'all')
	{
		$definition_names = $this->Attribute->get_definitions_by_flags(Attribute::SHOW_IN_RECEIVINGS);

		$inputs = array('start_date' => $start_date, 'end_date' => $end_date, 'receiving_type' => $receiving_type, 'location_id' => $location_id, 'definition_ids' => array_keys($definition_names));

		$this->load->model('reports/Detailed_receivings');
		$model = $this->Detailed_receivings;

		$model->create($inputs);

		$columns = $model->getDataColumns();
		$columns['details'] = array_merge($columns['details'], $definition_names);

		$headers = $this->xss_clean($columns);
		$report_data = $model->getData($inputs);

		$summary_data = array();
		$details_data = array();

		$show_locations = $this->xss_clean($this->Stock_location->multiple_locations());

		foreach($report_data['summary'] as $key => $row)
		{
			$summary_data[] = $this->xss_clean(array(
				'id' => $row['receiving_id'],
				'receiving_date' => to_date(strtotime($row['receiving_date'])),
				'quantity' => to_quantity_decimals($row['items_purchased']),
				'employee_name' => $row['employee_name'],
				'supplier_name' => $row['supplier_name'],
				'total' => to_currency($row['total']),
				'profit' => to_currency($row['profit']),
				'payment_type' => $row['payment_type'],
				'reference' => $row['reference'],
				'comment' => $row['comment'],
				'edit' => anchor('receivings/edit/' . $row['receiving_id'], '<span class="glyphicon glyphicon-edit"></span>',
					array('class' => 'modal-dlg print_hide', 'data-btn-delete' => $this->lang->line('common_delete'), 'data-btn-submit' => $this->lang->line('common_submit'), 'title' => $this->lang->line('receivings_update'))
				)
			));

			foreach($report_data['details'][$key] as $drow)
			{
				$quantity_purchased = $drow['receiving_quantity'] > 1 ? to_quantity_decimals($drow['quantity_purchased']) . ' x ' . to_quantity_decimals($drow['receiving_quantity']) : to_quantity_decimals($drow['quantity_purchased']);
				if($show_locations)
				{
					$quantity_purchased .= ' [' . $this->Stock_location->get_location_name($drow['item_location']) . ']';
				}

				$attribute_values = expand_attribute_values($definition_names, $drow);

				$details_data[$row['receiving_id']][] = $this->xss_clean(array_merge(array(
					$drow['item_number'],
					$drow['name'],
					$drow['category'],
					$quantity_purchased,
					to_currency($drow['total']),
					($drow['discount_type'] == PERCENT)? $drow['discount'].'%':to_currency($drow['discount'])), $attribute_values));
			}
		}

		$data = array(
			'title' => $this->lang->line('reports_detailed_receivings_report'),
			'subtitle' => $this->_get_subtitle_report(array('start_date' => $start_date, 'end_date' => $end_date)),
			'headers' => $headers,
			'editable' => 'receivings',
			'summary_data' => $summary_data,
			'details_data' => $details_data,
			'overall_summary_data' => $this->xss_clean($model->getSummaryData($inputs))
		);

		$this->load->view('reports/tabular_details', $data);
	}

	public function inventory_low()
	{
		$inputs = array();

		$this->load->model('reports/Inventory_low');
		$model = $this->Inventory_low;

		$report_data = $model->getData($inputs);

		$tabular_data = array();
		foreach($report_data as $row)
		{
			$tabular_data[] = $this->xss_clean(array(
				'item_name' => $row['name'],
				'item_number' => $row['item_number'],
				'quantity' => to_quantity_decimals($row['quantity']),
				'reorder_level' => to_quantity_decimals($row['reorder_level']),
				'location_name' => $row['location_name']
			));
		}

		$data = array(
			'title' => $this->lang->line('reports_inventory_low_report'),
			'subtitle' => '',
			'headers' => $this->xss_clean($model->getDataColumns()),
			'data' => $tabular_data,
			'summary_data' => $this->xss_clean($model->getSummaryData($inputs))
		);

		$this->load->view('reports/tabular', $data);
	}

	public function inventory_summary_input()
	{
		$this->load->model('reports/Inventory_summary');
		$model = $this->Inventory_summary;

		$data = array();
		$data['item_count'] = $model->getItemCountDropdownArray();

		$stock_locations = $this->xss_clean($this->Stock_location->get_allowed_locations());
		$stock_locations['all'] = $this->lang->line('reports_all');
		$data['stock_locations'] = array_reverse($stock_locations, TRUE);

		$this->load->view('reports/inventory_summary_input', $data);
	}

	public function inventory_summary($location_id = 'all', $item_count = 'all')
	{
		$inputs = array('location_id' => $location_id, 'item_count' => $item_count);

		$this->load->model('reports/Inventory_summary');
		$model = $this->Inventory_summary;

		$report_data = $model->getData($inputs);

		$tabular_data = array();
		foreach($report_data as $row)
		{
			$tabular_data[] = $this->xss_clean(array(
				'item_name' => $row['name'],
				'item_number' => $row['item_number'],
				'category' => $row['category'],
				'quantity' => to_quantity_decimals($row['quantity']),
				'low_sell_quantity' => to_quantity_decimals($row['low_sell_quantity']),
				'reorder_level' => to_quantity_decimals($row['reorder_level']),
				'location_name' => $row['location_name'],
				'cost_price' => to_currency($row['cost_price']),
				'unit_price' => to_currency($row['unit_price']),
				'subtotal' => to_currency($row['sub_total_value'])
			));
		}
		
		$data = array(
			'title' => $this->lang->line('reports_inventory_summary_report'),
			'subtitle' => '',
			'headers' => $this->xss_clean($model->getDataColumns()),
			'data' => $tabular_data,
			'summary_data' => $this->xss_clean($model->getSummaryData($report_data))
		);

		$this->load->view('reports/tabular', $data);
	}
	
	public function balance_sheet(){
		
		$this->load->model('reports/Cash_in_hand');
		$model = $this->Cash_in_hand;

		$report_data = $model->getTotalPayment();
    $data = array(
      'title'           => 'Balance Sheet',
      'subtitle'        => '',
      'report_data'     => $report_data
    );

		$this->load->view('reports/balance_sheet', $data);
	}

	//	Returns subtitle for the reports
	private function _get_subtitle_report($inputs)
	{
		$subtitle = '';

		if(empty($this->config->item('date_or_time_format')))
		{
			$subtitle .= date($this->config->item('dateformat'), strtotime($inputs['start_date'])) . ' - ' .date($this->config->item('dateformat'), strtotime($inputs['end_date']));
		}
		else
		{
			$subtitle .= date($this->config->item('dateformat').' '.$this->config->item('timeformat'), strtotime(rawurldecode($inputs['start_date']))) . ' - ' . date($this->config->item('dateformat').' '.$this->config->item('timeformat'), strtotime(rawurldecode($inputs['end_date'])));
		}

		return $subtitle;
	}
}
