<?php
/**
 * @var string $controller_name
 * @var string $table_headers
 * @var array<string, string> $statuses
 * @var array<int|string, string> $suppliers
 * @var array $config
 */

$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$hasTimes = !empty($config['date_or_time_format']);
$rangeStart = mktime(0, 0, 0, 1, 1, 2010);
$rangeEnd = strtotime('today 23:59:59');
$escapeOptions = static fn (string $label): string => esc(html_entity_decode($label, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
?>

<?= view('partial/header') ?>

<script type="text/javascript">
    $(document).ready(function() {
        <?= view('partial/daterangepicker') ?>

        // All claims by default, so that an old open claim is not hidden
        start_date = <?= json_encode(date($hasTimes ? 'Y-m-d H:i:s' : 'Y-m-d', $rangeStart), $jsonFlags) ?>;
        end_date = <?= json_encode(date($hasTimes ? 'Y-m-d H:i:s' : 'Y-m-d', $rangeEnd), $jsonFlags) ?>;
        const dateRange = $('#daterangepicker').data('daterangepicker');
        dateRange.setStartDate(<?= json_encode($hasTimes ? to_datetime($rangeStart) : to_date($rangeStart), $jsonFlags) ?>);
        dateRange.setEndDate(<?= json_encode($hasTimes ? to_datetime($rangeEnd) : to_date($rangeEnd), $jsonFlags) ?>);

        $('#filters').on('hidden.bs.select', function() {
            table_support.refresh();
        });

        $('#supplier_filter').on('changed.bs.select', function() {
            table_support.refresh();
        });

        $('#daterangepicker').on('apply.daterangepicker', function() {
            table_support.refresh();
        });

        <?= view('partial/bootstrap_tables_locale') ?>

        table_support.init({
            resource: '<?= esc($controller_name) ?>',
            headers: <?= $table_headers ?>,
            pageSize: <?= (int) $config['lines_per_page'] ?>,
            uniqueId: 'warranty_id',
            queryParams: function() {
                return $.extend(arguments[0], {
                    start_date: start_date,
                    end_date: end_date,
                    filters: $('#filters').val(),
                    supplier_id: $('#supplier_filter').val()
                });
            }
        });

        const openClaim = function(warrantyId, serial) {
            const title = warrantyId > 0 ? <?= json_encode(lang('Warranties.update'), $jsonFlags) ?> : <?= json_encode(lang('Warranties.new'), $jsonFlags) ?>;

            // jQuery keeps the first data-href it reads, so the data has to change, not the attribute
            $('#warranty_form_launcher')
                .data('href', 'warranties/view/' + warrantyId + '?serial=' + encodeURIComponent(serial))
                .attr('title', title)
                .click();
        };

        $('#serial_scan').on('keydown', function(event) {
            const serial = $(this).val().trim();

            if (event.which !== 13) {
                return;
            }

            event.preventDefault();

            if (serial) {
                $(this).val('');
                $.getJSON('warranties/lookupSerial', { serial: serial }, function(response) {
                    openClaim(response.open_claim ? response.open_claim.warranty_id : <?= NEW_ENTRY ?>, serial);
                });
            }
        });
    });
</script>

<div id="title_bar" class="btn-toolbar print_hide">
    <div class="pull-left" style="max-width: 280px; width: 100%;">
        <div class="input-group input-group-sm">
            <span class="input-group-addon"><span class="glyphicon glyphicon-barcode"></span></span>
            <?= form_input([
                'name'        => 'serial_scan',
                'id'          => 'serial_scan',
                'class'       => 'form-control input-sm',
                'maxlength'   => 64,
                'placeholder' => lang('Warranties.scan_placeholder'),
            ]) ?>
        </div>
    </div>
    <button class="btn btn-info btn-sm pull-right modal-dlg modal-dlg-wide" data-btn-submit="<?= esc(lang('Common.submit'), 'attr') ?>" data-href="warranties/view" title="<?= esc(lang('Warranties.new'), 'attr') ?>">
        <span class="glyphicon glyphicon-tags">&nbsp;</span><?= esc(lang('Warranties.new')) ?>
    </button>
    <button id="warranty_form_launcher" class="modal-dlg modal-dlg-wide" data-btn-submit="<?= esc(lang('Common.submit'), 'attr') ?>" data-href="warranties/view" style="display: none;"></button>
</div>

<div id="toolbar">
    <div class="pull-left form-inline" role="toolbar">
        <button id="delete" class="btn btn-default btn-sm print_hide">
            <span class="glyphicon glyphicon-trash">&nbsp;</span><?= lang('Common.delete') ?>
        </button>

        <?= form_input(['name' => 'daterangepicker', 'class' => 'form-control input-sm', 'id' => 'daterangepicker']) ?>
        <?= form_multiselect('filters[]', array_map($escapeOptions, $statuses), [], [
            'id'                        => 'filters',
            'data-none-selected-text'   => lang('Common.none_selected_text'),
            'class'                     => 'selectpicker show-menu-arrow',
            'data-selected-text-format' => 'count > 1',
            'data-style'                => 'btn-default btn-sm',
            'data-width'                => 'fit',
        ]) ?>
        <?= form_dropdown('supplier_id', array_map($escapeOptions, $suppliers), '', [
            'id'               => 'supplier_filter',
            'class'            => 'selectpicker show-menu-arrow',
            'data-live-search' => 'true',
            'data-style'       => 'btn-default btn-sm',
            'data-width'       => 'fit',
        ]) ?>
    </div>
</div>

<div id="table_holder">
    <table id="table"></table>
</div>

<?= view('partial/footer') ?>
