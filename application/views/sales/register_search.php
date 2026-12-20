<?php $this->load->view("partial/header"); ?>

<style>
	.sales-search-bar { display: flex; gap: 10px; align-items: end; flex-wrap: wrap; margin-bottom: 20px; }
	.sales-search-field { display: flex; flex-direction: column; gap: 5px; }
	.sales-search-field input[type="text"] { width: 320px; }
	.sales-search-table { width: 100%; }
	.sales-search-table th,
	.sales-search-table td { vertical-align: middle; }
	.sales-search-empty { padding: 30px; text-align: center; }
</style>

<div id="title_bar" class="btn-toolbar">
	<?php echo anchor("sales", '<span class="glyphicon glyphicon-shopping-cart">&nbsp</span>' . $this->lang->line('sales_register'), array('class'=>'btn btn-info btn-sm pull-right')); ?>
</div>

<div class="panel panel-default">
	<div class="panel-body">
		<h3>Sales Register Search</h3>

		<?php echo form_open('sales/register_search', array('method'=>'get', 'class'=>'sales-search-bar')); ?>
			<div class="sales-search-field">
				<label for="start_date">From Date</label>
				<input type="date" id="start_date" name="start_date" class="form-control input-sm" value="<?php echo htmlspecialchars($start_date, ENT_QUOTES, 'UTF-8'); ?>">
			</div>
			<div class="sales-search-field">
				<label for="end_date">To Date</label>
				<input type="date" id="end_date" name="end_date" class="form-control input-sm" value="<?php echo htmlspecialchars($end_date, ENT_QUOTES, 'UTF-8'); ?>">
			</div>
			<div class="sales-search-field">
				<label for="search">Receipt ID / Customer ID / Mobile / Customer Name</label>
				<input type="text" id="search" name="search" class="form-control input-sm" placeholder="POS 3620, 205, 03129876543, Muhammad" value="<?php echo htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>">
			</div>
			<button type="submit" class="btn btn-primary btn-sm">
				<span class="glyphicon glyphicon-search">&nbsp</span>Search
			</button>
			<?php echo anchor('sales/register_search', 'Reset', array('class'=>'btn btn-default btn-sm')); ?>
		<?php echo form_close(); ?>

		<?php if (count($records) > 0): ?>
			<table class="table table-striped table-bordered sales-search-table">
				<thead>
					<tr>
						<th>Receipt ID</th>
						<th>Customer ID</th>
						<th>Date / Time</th>
						<th>Customer</th>
						<th>Mobile</th>
						<th>Payment</th>
						<th class="text-right">Total</th>
						<th class="text-right">Balance</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($records as $record): ?>
						<tr>
							<td>
								<?php echo anchor('sales/receipt/' . $record->sale_id, 'POS ' . htmlspecialchars($record->sale_id, ENT_QUOTES, 'UTF-8')); ?>
							</td>
							<td><?php echo htmlspecialchars($record->customer_id, ENT_QUOTES, 'UTF-8'); ?></td>
							<td><?php echo date('d/m/Y H:i:s', strtotime($record->sale_time)); ?></td>
							<td><?php echo htmlspecialchars($record->customer_name, ENT_QUOTES, 'UTF-8'); ?></td>
							<td><?php echo htmlspecialchars($record->phone_number, ENT_QUOTES, 'UTF-8'); ?></td>
							<td><?php echo htmlspecialchars($record->payment_type ?: 'Not paid', ENT_QUOTES, 'UTF-8'); ?></td>
							<td class="text-right"><?php echo to_currency($record->sale_total); ?></td>
							<td class="text-right"><?php echo to_currency(max(0, $record->sale_total - $record->payment_total)); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php else: ?>
			<div class="alert alert-info sales-search-empty">No sales records found.</div>
		<?php endif; ?>
	</div>
</div>

<?php $this->load->view("partial/footer"); ?>
