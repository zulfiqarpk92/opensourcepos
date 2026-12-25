<?php $this->load->view("partial/header"); ?>

<?php
if(isset($error_message))
{
	echo "<div class='alert alert-dismissible alert-danger'>".$error_message."</div>";
	exit;
}
?>

<?php $this->load->view('partial/print_receipt', array('print_after_sale'=>$print_after_sale, 'selected_printer'=>'invoice_printer')); ?>

<div class="print_hide" id="control_buttons" style="text-align:right">
	<a href="javascript:printdoc();" class="btn btn-info btn-sm">
		<span class="glyphicon glyphicon-print">&nbsp</span><?php echo $this->lang->line('common_print'); ?>
	</a>
	<?php if(isset($customer_email) && !empty($customer_email)): ?>
		<a href="javascript:void(0);" class="btn btn-info btn-sm" id="show_email_button">
			<span class="glyphicon glyphicon-envelope">&nbsp</span><?php echo $this->lang->line('sales_send_invoice'); ?>
		</a>
	<?php endif; ?>
	<?php $this->load->view('partial/whatsapp_button', array(
		'whatsapp_phone' => isset($customer_phone) ? $customer_phone : '',
		'whatsapp_name' => isset($customer) ? $customer : '',
		'whatsapp_doc' => 'invoice'
	)); ?>
	<?php echo anchor("sales", '<span class="glyphicon glyphicon-shopping-cart">&nbsp</span>' . $this->lang->line('sales_register'), array('class'=>'btn btn-info btn-sm', 'id'=>'show_sales_button')); ?>
</div>

<div id="receipt_wrapper" style="font-size:<?php echo $this->config->item('receipt_font_size'); ?>px">
	<div id="receipt_header">
		<?php if($this->config->item('company_logo') != ''): ?>
			<div id="company_name">
				<img id="image" src="<?php echo base_url('uploads/' . $this->config->item('company_logo')); ?>" alt="company_logo">
			</div>
		<?php endif; ?>

		<?php if($this->config->item('receipt_show_company_name')): ?>
			<div id="company_name"><?php echo $this->config->item('company'); ?></div>
		<?php endif; ?>

		<div id="company_address"><?php echo nl2br($this->config->item('address')); ?></div>
		<div id="company_phone"><?php echo $this->config->item('phone'); ?></div>
		<div id="sale_receipt"><?php echo $this->lang->line('sales_invoice'); ?></div>
		<div id="sale_time"><?php echo $transaction_time; ?></div>
	</div>

	<div id="receipt_general_info">
		<?php if(isset($customer)): ?>
			<div id="customer"><?php echo $this->lang->line('customers_customer') . ': ' . $customer; ?></div>
		<?php endif; ?>

		<div id="sale_id"><?php echo $this->lang->line('sales_id') . ': ' . $sale_id; ?></div>
		<div id="invoice_number"><?php echo $this->lang->line('sales_invoice_number') . ': ' . $invoice_number; ?></div>
		<div id="employee"><?php echo $this->lang->line('employees_employee') . ': ' . $employee; ?></div>
	</div>

	<table id="receipt_items">
		<tr>
			<th style="width:40%;"><?php echo $this->lang->line('sales_description_abbrv'); ?></th>
			<th><?php echo $this->lang->line('sales_price'); ?></th>
			<th><?php echo $this->lang->line('sales_quantity'); ?></th>
			<th class="total-value"><?php echo $this->lang->line('sales_total'); ?></th>
			<th class="total-value"><?php echo $this->lang->line('discount'); ?></th>
			<th class="total-value"><?php echo $this->lang->line('after_discount'); ?></th>
		</tr>

		<?php foreach($cart as $line=>$item): ?>
			<?php if($item['print_option'] == PRINT_YES): ?>
				<tr>
					<td><?php echo ucfirst($item['name'] . ' ' . $item['attribute_values']); ?></td>
					<td><?php echo to_currency($item['price']); ?></td>
					<td><?php echo to_quantity_decimals($item['quantity']); ?></td>
					<td class="total-value"><?php echo to_currency($item['total']); ?></td>
					<td class="total-value"><?php echo $item['discount'] > 0 ? (($item['discount_type']==FIXED) ? to_currency($item['discount']) : number_format($item['discount'], 0) . '%') : '-'; ?></td>
					<td class="total-value"><?php echo to_currency($item['discounted_total']); ?></td>
				</tr>
			<?php endif; ?>
		<?php endforeach; ?>

		<?php if($this->config->item('receipt_show_total_discount') && $discount > 0): ?>
			<tr>
				<td colspan="5" style="text-align:right;border-top:2px solid #000;"><?php echo $this->lang->line('sales_sub_total'); ?></td>
				<td style="text-align:right;border-top:2px solid #000;"><?php echo to_currency($prediscount_subtotal); ?></td>
			</tr>
			<tr>
				<td colspan="5" class="total-value">Product <?php echo $this->lang->line('sales_customer_discount'); ?>:</td>
				<td class="total-value"><?php echo to_currency($discount * -1); ?></td>
			</tr>
		<?php endif; ?>

		<?php if($this->config->item('receipt_show_taxes')): ?>
			<tr>
				<td colspan="5" style="text-align:right;border-top:2px solid #000;"><?php echo $this->lang->line('sales_sub_total'); ?></td>
				<td style="text-align:right;border-top:2px solid #000;"><?php echo to_currency($subtotal); ?></td>
			</tr>
			<?php foreach($taxes as $tax_group_index=>$tax): ?>
				<tr>
					<td colspan="5" class="total-value"><?php echo (float)$tax['tax_rate'] . '% ' . $tax['tax_group']; ?>:</td>
					<td class="total-value"><?php echo to_currency_tax($tax['sale_tax_amount']); ?></td>
				</tr>
			<?php endforeach; ?>
		<?php endif; ?>

		<tr>
			<td colspan="5" style="text-align:right;border-top:2px solid #000;"><?php echo $this->lang->line('sales_total'); ?></td>
			<td style="text-align:right;border-top:2px solid #000;"><?php echo to_currency($total); ?></td>
		</tr>

		<?php
		$only_sale_check = FALSE;
		foreach($payments as $payment_id=>$payment)
		{
			$only_sale_check |= $payment['payment_type'] == $this->lang->line('sales_check');
			$splitpayment = explode(':', $payment['payment_type']);
		?>
			<tr>
				<td colspan="5" style="text-align:right;"><?php echo $splitpayment[0] === 'Discount' ? 'Bill Discount' : $splitpayment[0]; ?></td>
				<td class="total-value"><?php echo to_currency(($payment['payment_amount'] - $payment['cash_refund']) * -1); ?></td>
			</tr>
		<?php
		}
		?>

		<tr>
			<td colspan="5" style="text-align:right;"><?php echo $this->lang->line($amount_change >= 0 ? ($only_sale_check ? 'sales_check_balance' : 'sales_change_due') : 'sales_amount_due'); ?></td>
			<td class="total-value"><?php echo to_currency($amount_change); ?></td>
		</tr>
	</table>

	<div id="sale_return_policy">
		<?php echo nl2br($this->config->item('return_policy')); ?>
	</div>

	<?php if(!empty($barcode)): ?>
		<div id="barcode">
			<img src="data:image/png;base64,<?php echo $barcode; ?>" alt="<?php echo htmlspecialchars($sale_id, ENT_QUOTES, 'UTF-8'); ?>"><br>
			<?php echo $sale_id; ?>
		</div>
	<?php endif; ?>
</div>

<?php $this->load->view("partial/footer"); ?>
