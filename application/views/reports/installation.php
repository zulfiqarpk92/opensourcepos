<?php $this->load->view("partial/header"); ?>

<script type="text/javascript">
	dialog_support.init("a.modal-dlg");
</script>

<style type="text/css">
	.installation-actions .btn { margin: 0 2px 2px 0; }
	.installation-actions .label { margin-right: 4px; }
</style>

<div id="page_title"><?php echo $title ?></div>

<div id="page_subtitle"><?php echo $subtitle ?></div>

<div class="whatsapp-toolbar print_hide">
	<?php $this->load->view('partial/whatsapp_button', array('whatsapp_doc' => 'task')); ?>
</div>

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
				<div class="form-group" id="installation_modal_remaining_group" style="display:none;">
					<label><?php echo $this->lang->line('reports_installation_remaining'); ?></label>
					<div id="installation_modal_remaining"></div>
					<p class="help-block" id="installation_modal_help"></p>
				</div>
				<div class="form-group" id="installation_modal_amount_group">
					<label for="installation_modal_amount" id="installation_modal_label"></label>
					<input type="number" min="0" step="0.01" class="form-control" id="installation_modal_amount" />
				</div>
				<div class="form-group" id="installation_modal_date_group" style="display:none;">
					<label for="installation_modal_date"><?php echo $this->lang->line('reports_installation_paid_date_prompt'); ?></label>
					<input type="text" class="form-control" id="installation_modal_date" />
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
		var todayDate = '<?php echo to_date(time()); ?>';
		var dateFormat = '<?php echo dateformat_momentjs($this->config->item('dateformat')); ?>';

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

		$('#installation_modal_date').datetimepicker({
			format: dateFormat,
			locale: '<?php echo current_language_code(); ?>'
		});

		function notify_error(message)
		{
			$.notify({ message: message }, { type: 'danger' });
		}

		function submit_installation_update(sale_id, action, amount, paid_date)
		{
			$.ajax({
				url: '<?php echo site_url("reports/installation_update"); ?>',
				type: 'POST',
				dataType: 'json',
				data: {
					sale_id: sale_id,
					action: action,
					amount: amount,
					paid_date: paid_date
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

		function open_installation_modal(options)
		{
			pendingAction = options.action;
			pendingSaleId = options.saleId;
			$('#installation_modal_title').text(options.title);
			$('#installation_modal_label').text(options.label || '');
			$('#installation_modal_amount').val(options.defaultAmount || '');
			$('#installation_modal_date').val(options.defaultDate || todayDate);
			$('#installation_modal_error').text('');
			$('#installation_modal_help').text(options.help || '');
			$('#installation_modal_remaining').text(options.remainingText || '');

			if(options.showAmount)
			{
				$('#installation_modal_amount_group').show();
			}
			else
			{
				$('#installation_modal_amount_group').hide();
			}

			if(options.showDate)
			{
				$('#installation_modal_date_group').show();
			}
			else
			{
				$('#installation_modal_date_group').hide();
			}

			if(options.showRemaining)
			{
				$('#installation_modal_remaining_group').show();
			}
			else
			{
				$('#installation_modal_remaining_group').hide();
			}

			$('#installation_modal').modal('show');
			setTimeout(function()
			{
				if(options.showAmount)
				{
					$('#installation_modal_amount').focus().select();
				}
				else
				{
					$('#installation_modal_date').focus().select();
				}
			}, 300);
		}

		$(document).on('click', '.install-edit', function()
		{
			open_installation_modal({
				title: '<?php echo $this->lang->line('reports_installation_edit'); ?>',
				label: '<?php echo $this->lang->line('reports_installation_edit_prompt'); ?>',
				saleId: $(this).data('sale-id'),
				action: 'edit',
				defaultAmount: $(this).data('amount'),
				showAmount: true,
				showDate: false,
				showRemaining: false
			});
		});

		$(document).on('click', '.install-custom-paid', function()
		{
			open_installation_modal({
				title: '<?php echo $this->lang->line('reports_installation_custom_paid'); ?>',
				label: '<?php echo $this->lang->line('reports_installation_custom_paid_prompt'); ?>',
				saleId: $(this).data('sale-id'),
				action: 'custom_paid',
				defaultAmount: '',
				defaultDate: $(this).data('paid-date') || todayDate,
				remainingText: $(this).data('khata-label') || $(this).data('khata'),
				help: '<?php echo $this->lang->line('reports_installation_custom_paid_help'); ?>',
				showAmount: true,
				showDate: true,
				showRemaining: true
			});
		});

		$(document).on('click', '.install-paid', function()
		{
			open_installation_modal({
				title: '<?php echo $this->lang->line('reports_installation_paid'); ?>',
				saleId: $(this).data('sale-id'),
				action: 'paid',
				defaultDate: $(this).data('paid-date') || todayDate,
				showAmount: false,
				showDate: true,
				showRemaining: false
			});
		});

		$(document).on('click', '.install-paid-date', function()
		{
			open_installation_modal({
				title: '<?php echo $this->lang->line('reports_installation_change_date'); ?>',
				saleId: $(this).data('sale-id'),
				action: 'paid_date',
				defaultDate: $(this).data('paid-date') || todayDate,
				showAmount: false,
				showDate: true,
				showRemaining: false
			});
		});

		$('#installation_modal_save').on('click', function()
		{
			var amount = $('#installation_modal_amount').val();
			var paidDate = $('#installation_modal_date').val();
			var needsAmount = pendingAction == 'edit' || pendingAction == 'custom_paid';
			var needsDate = pendingAction == 'paid' || pendingAction == 'custom_paid' || pendingAction == 'paid_date';

			if(needsAmount && (amount === '' || isNaN(amount) || Number(amount) < 0 || (pendingAction == 'custom_paid' && Number(amount) <= 0)))
			{
				$('#installation_modal_error').text('<?php echo $this->lang->line('reports_installation_invalid_amount'); ?>');
				return;
			}

			if(needsDate && (!paidDate || !moment(paidDate, dateFormat, true).isValid()))
			{
				$('#installation_modal_error').text('<?php echo $this->lang->line('reports_installation_invalid_date'); ?>');
				return;
			}

			submit_installation_update(pendingSaleId, pendingAction, amount, paidDate);
		});

		$('#installation_modal_amount, #installation_modal_date').on('keydown', function(event)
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
