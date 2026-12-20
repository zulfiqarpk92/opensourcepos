<?php $this->load->view("partial/header"); ?>

<script type="text/javascript">
$(document).ready(function()
{
	function escape_filter_value(value) {
		return $('<div>').text(value == null ? '' : value).html();
	}

	$(document).on('click', '.receiving-filter-link', function(event) {
		event.preventDefault();
		var $search = $("#table").closest(".bootstrap-table").find(".fixed-table-toolbar .search input");
		var value = $(this).attr('data-value');
		var type = $(this).attr('data-type');
		$search.val(type == 'receiving_id' ? 'RECV ' + value : value).trigger('keyup');
	});

	// when any filter is clicked and the dropdown window is closed
	$('#filters').on('hidden.bs.select', function(e) {
		table_support.refresh();
	});
	
	// load the preset datarange picker
	<?php $this->load->view('partial/daterangepicker'); ?>

	$("#daterangepicker").on('apply.daterangepicker', function(ev, picker) {
		table_support.refresh();
	});

	<?php $this->load->view('partial/bootstrap_tables_locale'); ?>

	table_support.init({
		resource: '<?php echo site_url($controller_name);?>',
		headers: <?php echo $table_headers; ?>,
		pageSize: <?php echo $this->config->item('lines_per_page'); ?>,
		uniqueId: 'receiving_id',
		onLoadSuccess: function(response) {
			if($("#table tbody tr").length > 1) {
				$("#payment_summary").html(response.payment_summary);
				$("#table tbody tr:last td:first").html("");
			}
			$("#table").closest(".bootstrap-table").find(".fixed-table-toolbar .search input")
				.attr("placeholder", "Receiving ID, Supplier ID, Mobile, Reference or Supplier");
		},
		queryParams: function() {
			return $.extend(arguments[0], {
				start_date: start_date,
				end_date: end_date,
				filters: $("#filters").val() || [""]
			});
		},
		columns: {
			'receiving_id': {
				formatter: function(value) {
					return '<a href="#" class="receiving-filter-link" data-type="receiving_id" data-value="' +
						escape_filter_value(value) + '">' + escape_filter_value(value) + '</a>';
				}
			},
			'supplier': {
				formatter: function(value) {
					return '<a href="#" class="receiving-filter-link" data-type="supplier" data-value="' +
						escape_filter_value(value) + '">' + escape_filter_value(value) + '</a>';
				}
			},
			'invoice': {
				align: 'center'
			}
		}
	});
});
</script>

<?php $this->load->view('partial/print_receipt', array('print_after_sale'=>false, 'selected_printer'=>'takings_printer')); ?>

<div id="title_bar" class="print_hide btn-toolbar">
	<button onclick="javascript:printdoc()" class='btn btn-info btn-sm pull-right'>
		<span class="glyphicon glyphicon-print">&nbsp</span><?php echo $this->lang->line('common_print'); ?>
	</button>
	<?php echo anchor("receivings", '<span class="glyphicon glyphicon-shopping-cart">&nbsp</span>' . $this->lang->line('receivings_register'), array('class'=>'btn btn-info btn-sm pull-right', 'id'=>'show_receivings_button')); ?>
</div>

<div id="toolbar">
	<div class="pull-left form-inline" role="toolbar">
		<button id="delete" class="btn btn-default btn-sm print_hide">
			<span class="glyphicon glyphicon-trash">&nbsp</span><?php echo $this->lang->line("common_delete");?>
		</button>

		<?php echo form_input(array('name'=>'daterangepicker', 'class'=>'form-control input-sm', 'id'=>'daterangepicker')); ?>
		<?php echo form_multiselect('filters[]', $filters, '', array('id'=>'filters', 'data-none-selected-text'=>$this->lang->line('common_none_selected_text'), 'class'=>'selectpicker show-menu-arrow', 'data-selected-text-format'=>'count > 1', 'data-style'=>'btn-default btn-sm', 'data-width'=>'fit')); ?>
	</div>
</div>

<div id="table_holder">
	<table id="table"></table>
</div>

<div id="payment_summary">
</div>

<?php $this->load->view("partial/footer"); ?>
