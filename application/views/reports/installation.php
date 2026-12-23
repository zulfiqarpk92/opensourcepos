<?php $this->load->view("partial/header"); ?>

<script type="text/javascript">
	dialog_support.init("a.modal-dlg");
</script>

<style type="text/css">
	.installation-actions .btn { margin: 0 2px 2px 0; }
</style>

<div id="page_title"><?php echo $title ?></div>

<div id="page_subtitle"><?php echo $subtitle ?></div>

<div id="table_holder">
	<table id="table"></table>
</div>

<div id="report_summary">
	<?php
	foreach($summary_data as $name => $value)
	{
	?>
		<div class="summary_row"><?php echo $this->lang->line('reports_'.$name) . ': ' . to_currency($value); ?></div>
	<?php
	}
	?>
</div>

<div class="modal fade" id="installation_modal" tabindex="-1" role="dialog">
	<div class="modal-dialog" role="document">
		<div class="modal-content">
			<div class="modal-header">
				<button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
				<h4 class="modal-title" id="installation_modal_title"></h4>
			</div>
			<div class="modal-body">
				<div class="form-group">
					<label for="installation_modal_amount" id="installation_modal_label"></label>
					<input type="number" min="0" step="0.01" class="form-control" id="installation_modal_amount" />
				</div>
				<div class="text-danger" id="installation_modal_error"></div>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-default" data-dismiss="modal"><?php echo $this->lang->line('common_close'); ?></button>
				<button type="button" class="btn btn-primary" id="installation_modal_save"><?php echo $this->lang->line('common_submit'); ?></button>
			</div>
		</div>
	</div>
</div>

<script type="text/javascript">
	$(document).ready(function()
	{
		<?php $this->load->view('partial/bootstrap_tables_locale'); ?>

		var pendingAction = null;
		var pendingSaleId = null;

		$('#table').bootstrapTable({
			columns: <?php echo transform_headers($headers, TRUE, FALSE); ?>,
			stickyHeader: true,
			pageSize: <?php echo $this->config->item('lines_per_page'); ?>,
			striped: true,
			sortable: true,
			showExport: true,
			exportDataType: 'all',
			exportTypes: ['json', 'xml', 'csv', 'txt', 'sql', 'excel', 'pdf'],
			pagination: true,
			showColumns: true,
			data: <?php echo json_encode($data); ?>,
			iconSize: 'sm',
			paginationVAlign: 'bottom',
			escape: false
		});
		var tblHeader = document.getElementsByClassName('fixed-table-toolbar');
		if(tblHeader && tblHeader.length > 0){
			tblHeader[0].classList.add('print_hide');
		}

		function notify_error(message)
		{
			$.notify({ message: message }, { type: 'danger' });
		}

		function submit_installation_update(sale_id, action, amount)
		{
			$.ajax({
				url: '<?php echo site_url("reports/installation_update"); ?>',
				type: 'POST',
				dataType: 'json',
				data: {
					sale_id: sale_id,
					action: action,
					amount: amount
				},
				success: function(response)
				{
					if(response && response.success)
					{
						window.location.reload();
					}
					else
					{
						var message = (response && response.message) ? response.message : '<?php echo $this->lang->line('reports_installation_invalid_amount'); ?>';
						$('#installation_modal_error').text(message);
						notify_error(message);
					}
				},
				error: function()
				{
					notify_error('<?php echo $this->lang->line('reports_installation_invalid_amount'); ?>');
				}
			});
		}

		function open_amount_modal(title, label, sale_id, action, defaultAmount)
		{
			pendingAction = action;
			pendingSaleId = sale_id;
			$('#installation_modal_title').text(title);
			$('#installation_modal_label').text(label);
			$('#installation_modal_amount').val(defaultAmount);
			$('#installation_modal_error').text('');
			$('#installation_modal').modal('show');
			setTimeout(function() { $('#installation_modal_amount').focus().select(); }, 300);
		}

		$(document).on('click', '.install-edit', function()
		{
			open_amount_modal(
				'<?php echo $this->lang->line('reports_installation_edit'); ?>',
				'<?php echo $this->lang->line('reports_installation_edit_prompt'); ?>',
				$(this).data('sale-id'),
				'edit',
				$(this).data('amount')
			);
		});

		$(document).on('click', '.install-custom-paid', function()
		{
			open_amount_modal(
				'<?php echo $this->lang->line('reports_installation_custom_paid'); ?>',
				'<?php echo $this->lang->line('reports_installation_custom_paid_prompt'); ?>',
				$(this).data('sale-id'),
				'custom_paid',
				$(this).data('khata')
			);
		});

		$(document).on('click', '.install-paid', function()
		{
			if(confirm('<?php echo $this->lang->line('reports_installation_paid_confirm'); ?>'))
			{
				submit_installation_update($(this).data('sale-id'), 'paid', '');
			}
		});

		$('#installation_modal_save').on('click', function()
		{
			var amount = $('#installation_modal_amount').val();
			if(amount === '' || isNaN(amount) || Number(amount) < 0 || (pendingAction == 'custom_paid' && Number(amount) <= 0))
			{
				$('#installation_modal_error').text('<?php echo $this->lang->line('reports_installation_invalid_amount'); ?>');
				return;
			}

			submit_installation_update(pendingSaleId, pendingAction, amount);
		});

		$('#installation_modal_amount').on('keydown', function(event)
		{
			if(event.key === 'Enter')
			{
				event.preventDefault();
				$('#installation_modal_save').click();
			}
		});
	});
</script>

<?php $this->load->view("partial/footer"); ?>
