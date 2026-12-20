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
	<?php echo anchor("sales", '<span class="glyphicon glyphicon-shopping-cart">&nbsp</span>' . $this->lang->line('sales_register'), array('class'=>'btn btn-info btn-sm', 'id'=>'show_sales_button')); ?>
</div>

<div class="rayyan-invoice">
	<div class="invoice-top">
		<div class="invoice-brand">
			<img src="<?php echo base_url('images/rayyan-cctv-logo.svg'); ?>" alt="Rayyan CCTV &amp; Digital Zone">
		</div>

		<div class="invoice-contact">
			<div class="contact-row">
				<span class="contact-icon">⌖</span>
				<span><strong>Address:</strong> Muhammad Rasan Market,<br>Dagai Road, Totalai, Khudukhel, Buner</span>
			</div>
			<div class="contact-row">
				<span class="contact-icon">◉</span>
				<span><strong>WhatsApp:</strong> 0345-6092099</span>
			</div>
		</div>
	</div>

	<div class="invoice-bill-row">
		<div class="invoice-customer">
			<h3>BILL TO:</h3>
			<div class="customer-line">
				<span>Customer Name:</span>
				<?php echo isset($customer) ? htmlspecialchars($customer, ENT_QUOTES, 'UTF-8') : 'Walk-in Customer'; ?>
			</div>
			<div class="customer-line">
				<span>Phone:</span>
				<?php echo !empty($customer_phone) ? htmlspecialchars($customer_phone, ENT_QUOTES, 'UTF-8') : ''; ?>
			</div>
			<div class="customer-line">
				<span>Address:</span>
				<?php echo !empty($customer_address) ? htmlspecialchars($customer_address, ENT_QUOTES, 'UTF-8') : ''; ?>
			</div>
		</div>

		<div class="invoice-meta">
			<h2>INVOICE</h2>
			<div><strong>Invoice No:</strong> <?php echo htmlspecialchars($invoice_number, ENT_QUOTES, 'UTF-8'); ?></div>
			<div><strong>Date:</strong> <?php echo htmlspecialchars($transaction_date, ENT_QUOTES, 'UTF-8'); ?></div>
			<div><strong>Due Date:</strong> Upon Receipt</div>
		</div>
	</div>

	<table class="invoice-items">
		<thead>
			<tr>
				<th>Item / Description</th>
				<th class="qty">Qty</th>
				<th class="price">Unit Price (PKR)</th>
				<th class="total">Total (PKR)</th>
			</tr>
		</thead>
		<tbody>
		<?php
		$row_count = 0;
		foreach($cart as $line=>$item)
		{
			if($item['print_option'] == PRINT_YES)
			{
				$row_count++;
		?>
			<tr>
				<td><?php echo htmlspecialchars(($item['is_serialized'] || $item['allow_alt_description']) && !empty($item['description']) ? $item['description'] : $item['name'] . ' ' . $item['attribute_values'], ENT_QUOTES, 'UTF-8'); ?></td>
				<td class="qty"><?php echo to_quantity_decimals($item['quantity']); ?></td>
				<td class="price"><?php echo to_currency($item['price']); ?></td>
				<td class="total"><?php echo to_currency($item['discounted_total']); ?></td>
			</tr>
		<?php
			}
		}
		for($blank_row = $row_count; $blank_row < 5; $blank_row++)
		{
		?>
			<tr class="blank-row"><td>&nbsp;</td><td></td><td></td><td></td></tr>
		<?php
		}
		?>
		</tbody>
	</table>

	<div class="invoice-bottom">
		<div class="invoice-notes">
			<h3>PAYMENT METHOD:</h3>
			<p><?php echo nl2br(htmlspecialchars($this->config->item('payment_message'), ENT_QUOTES, 'UTF-8')); ?></p>

			<h3>WARRANTY &amp; TERMS:</h3>
			<ul>
				<li>1-Year Official Warranty on Hikvision &amp; Dahua equipment.</li>
				<li>No warranty on burnt, damaged, or altered items.</li>
				<li>Goods once sold are non-refundable.</li>
			</ul>
		</div>

		<div class="invoice-summary">
			<div class="summary-row"><strong>Subtotal:</strong><span><?php echo to_currency($subtotal); ?></span></div>
			<?php foreach($taxes as $tax_group_index=>$tax): ?>
				<div class="summary-row"><strong><?php echo (float)$tax['tax_rate'] . '% ' . htmlspecialchars($tax['tax_group'], ENT_QUOTES, 'UTF-8'); ?>:</strong><span><?php echo to_currency_tax($tax['sale_tax_amount']); ?></span></div>
			<?php endforeach; ?>
			<div class="summary-row"><strong>Discount:</strong><span><?php echo to_currency(isset($prediscount_subtotal) ? max(0, $prediscount_subtotal - $subtotal) : 0); ?></span></div>
			<div class="grand-total"><strong>GRAND TOTAL:</strong><span><?php echo to_currency($total); ?> PKR</span></div>
			<div class="signature">Authorized Signature</div>
		</div>
	</div>

	<div class="invoice-footer">
		<div>Security Systems • Solar Solutions • Digital Electronics</div>
		<div>Thank you for your business!</div>
		<?php if(!empty($barcode)): ?>
			<div class="invoice-barcode"><img src="data:image/png;base64,<?php echo $barcode; ?>" alt="<?php echo htmlspecialchars($sale_id, ENT_QUOTES, 'UTF-8'); ?>"></div>
		<?php endif; ?>
	</div>
</div>

<script type="text/javascript">
window.onload = function() {
	if(window.jsPrintSetup) {
		<?php if(!$this->Appconfig->get('print_header')): ?>
			jsPrintSetup.setOption('headerStrLeft', '');
			jsPrintSetup.setOption('headerStrCenter', '');
			jsPrintSetup.setOption('headerStrRight', '');
		<?php endif; ?>
		<?php if(!$this->Appconfig->get('print_footer')): ?>
			jsPrintSetup.setOption('footerStrLeft', '');
			jsPrintSetup.setOption('footerStrCenter', '');
			jsPrintSetup.setOption('footerStrRight', '');
		<?php endif; ?>
	}
};
</script>

<?php $this->load->view("partial/footer"); ?>
