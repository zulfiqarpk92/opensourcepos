<?php
/**
 * @var object $claim
 * @var string $customer_name
 * @var string $supplier_name
 * @var array<string, string> $statuses
 * @var array $config
 */

$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$isNew = (int) $claim->warranty_id === NEW_ENTRY;
?>

<div id="required_fields_message"><?= lang('Common.fields_required_message') ?></div>
<ul id="error_message_box" class="error_message_box"></ul>

<?= form_open('warranties/save/' . (int) $claim->warranty_id, ['id' => 'warranty_form', 'class' => 'form-horizontal']) ?>
    <fieldset>
        <legend><?= esc(lang('Warranties.claim_info')) ?></legend>

        <?php if (!$isNew) { ?>
            <div class="form-group form-group-sm">
                <?= form_label(esc(lang('Warranties.warranty_id')), '', ['class' => 'control-label col-xs-3']) ?>
                <div class="col-xs-8"><p class="form-control-static"><?= (int) $claim->warranty_id ?></p></div>
            </div>
        <?php } ?>

        <div class="form-group form-group-sm">
            <?= form_label(esc(lang('Warranties.serial_number')), 'serial_number', ['class' => 'required text-danger control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <div class="input-group input-group-sm">
                    <span class="input-group-addon input-sm"><span class="glyphicon glyphicon-barcode"></span></span>
                    <?= form_input(['name' => 'serial_number', 'id' => 'serial_number', 'class' => 'form-control input-sm', 'value' => (string) $claim->serial_number, 'maxlength' => 64]) ?>
                </div>
                <span id="serial_lookup_message" class="help-block"></span>
            </div>
        </div>

        <div class="form-group form-group-sm">
            <?= form_label(esc(lang('Warranties.item')), 'item_name', ['class' => 'control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <?= form_input(['name' => 'item_name', 'id' => 'item_name', 'class' => 'form-control input-sm', 'value' => (string) $claim->item_name, 'maxlength' => 255]) ?>
                <input type="hidden" name="item_id" id="item_id" value="<?= esc((string) $claim->item_id, 'attr') ?>">
            </div>
        </div>

        <div class="form-group form-group-sm">
            <?= form_label(esc(lang('Warranties.customer')), 'customer_name', ['class' => 'control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <?= form_input(['name' => 'customer_name', 'id' => 'customer_name', 'class' => 'form-control input-sm', 'value' => $customer_name]) ?>
                <input type="hidden" name="customer_id" id="customer_id" value="<?= esc((string) $claim->customer_id, 'attr') ?>">
            </div>
        </div>

        <div class="form-group form-group-sm">
            <?= form_label(esc(lang('Warranties.sale_id')), 'sale_id', ['class' => 'control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <?= form_input(['name' => 'sale_id', 'id' => 'sale_id', 'class' => 'form-control input-sm', 'value' => (string) $claim->sale_id, 'readonly' => 'readonly']) ?>
            </div>
        </div>

        <div class="form-group form-group-sm">
            <?= form_label(esc(lang('Warranties.supplier')), 'supplier_name', ['class' => 'required text-danger control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <?= form_input(['name' => 'supplier_name', 'id' => 'supplier_name', 'class' => 'form-control input-sm', 'value' => $supplier_name]) ?>
                <input type="hidden" name="supplier_id" id="supplier_id" value="<?= esc((string) $claim->supplier_id, 'attr') ?>">
            </div>
        </div>

        <div class="form-group form-group-sm">
            <?= form_label(esc(lang('Warranties.sent_date')), 'sent_date', ['class' => 'required text-danger control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <div class="input-group input-group-sm">
                    <span class="input-group-addon input-sm"><span class="glyphicon glyphicon-calendar"></span></span>
                    <?= form_input(['name' => 'sent_date', 'id' => 'sent_date', 'class' => 'form-control input-sm datetime', 'value' => to_datetime(empty($claim->sent_date) ? time() : strtotime($claim->sent_date))]) ?>
                </div>
            </div>
        </div>

        <div class="form-group form-group-sm">
            <?= form_label(esc(lang('Warranties.issue_description')), 'issue_description', ['class' => 'required text-danger control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <?= form_textarea(['name' => 'issue_description', 'id' => 'issue_description', 'class' => 'form-control input-sm', 'rows' => 3, 'value' => (string) $claim->issue_description]) ?>
            </div>
        </div>

        <div class="form-group form-group-sm">
            <?= form_label(esc(lang('Warranties.claim_reference')), 'claim_reference', ['class' => 'control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <?= form_input(['name' => 'claim_reference', 'id' => 'claim_reference', 'class' => 'form-control input-sm', 'value' => (string) $claim->claim_reference, 'maxlength' => 64]) ?>
            </div>
        </div>
    </fieldset>

    <fieldset>
        <legend><?= esc(lang('Warranties.return_info')) ?></legend>

        <div class="form-group form-group-sm">
            <?= form_label(esc(lang('Warranties.status')), 'status', ['class' => 'required text-danger control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <?= form_dropdown('status', array_map(esc(...), $statuses), $claim->status, ['id' => 'status', 'class' => 'form-control input-sm']) ?>
            </div>
        </div>

        <div class="form-group form-group-sm">
            <?= form_label(esc(lang('Warranties.received_date')), 'received_date', ['class' => 'control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <div class="input-group input-group-sm">
                    <span class="input-group-addon input-sm"><span class="glyphicon glyphicon-calendar"></span></span>
                    <?= form_input(['name' => 'received_date', 'id' => 'received_date', 'class' => 'form-control input-sm datetime', 'value' => empty($claim->received_date) ? '' : to_datetime(strtotime($claim->received_date))]) ?>
                </div>
            </div>
        </div>

        <div class="form-group form-group-sm">
            <?= form_label(esc(lang('Warranties.additional_cost')), 'additional_cost', ['class' => 'control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <div class="input-group input-group-sm">
                    <?php if (!is_right_side_currency_symbol()) { ?>
                        <span class="input-group-addon input-sm"><b><?= esc($config['currency_symbol']) ?></b></span>
                    <?php } ?>
                    <?= form_input(['name' => 'additional_cost', 'id' => 'additional_cost', 'class' => 'form-control input-sm', 'value' => to_currency_no_money($claim->additional_cost)]) ?>
                    <?php if (is_right_side_currency_symbol()) { ?>
                        <span class="input-group-addon input-sm"><b><?= esc($config['currency_symbol']) ?></b></span>
                    <?php } ?>
                </div>
            </div>
        </div>

        <div class="form-group form-group-sm">
            <?= form_label(esc(lang('Warranties.resolution_notes')), 'resolution_notes', ['class' => 'control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <?= form_textarea(['name' => 'resolution_notes', 'id' => 'resolution_notes', 'class' => 'form-control input-sm', 'rows' => 3, 'value' => (string) $claim->resolution_notes]) ?>
            </div>
        </div>
    </fieldset>
<?= form_close() ?>

<script type="text/javascript">
    $(document).ready(function() {
        <?= view('partial/datepicker_locale') ?>

        const addSuggestions = function(name, source) {
            $('#' + name + '_name').autocomplete({
                source: source,
                minChars: 0,
                delay: 15,
                appendTo: '.modal-content',
                focus: function(event) {
                    event.preventDefault();
                },
                select: function(event, ui) {
                    event.preventDefault();
                    $('#' + name + '_id').val(ui.item.value);
                    $(this).val(ui.item.label);
                }
            }).on('input', function() {
                $('#' + name + '_id').val('');
            });
        };

        addSuggestions('item', 'items/suggest');
        addSuggestions('customer', 'customers/suggest');
        addSuggestions('supplier', 'suppliers/suggest');

        // Ids that a lookup filled in; a later lookup replaces them, but not what the user chose
        const suggestedIds = {};

        const showLookup = function(response) {
            const message = $('#serial_lookup_message').removeClass('text-success text-warning text-info');

            const sale = response.sale || {};

            ['item', 'customer', 'supplier'].forEach(function(name) {
                const id = $('#' + name + '_id');
                const label = $('#' + name + '_name');
                const saleId = String(sale[name + '_id'] || '');

                if (!label.val() || (id.val() && id.val() === suggestedIds[name])) {
                    id.val(saleId);
                    label.val(saleId ? sale[name + '_name'] : '');
                }

                suggestedIds[name] = id.val() === saleId ? saleId : '';
            });

            $('#sale_id').val(sale.sale_id || '');

            if (response.open_claim) {
                message.addClass('text-warning').text(response.open_claim.message);
            } else if (response.sale) {
                message.addClass('text-success').text(<?= json_encode(lang('Warranties.lookup_found'), $jsonFlags) ?>);
            } else {
                message.addClass('text-info').text(<?= json_encode(lang('Warranties.lookup_not_found'), $jsonFlags) ?>);
            }
        };

        let lookedUpSerial = <?= $isNew ? "''" : json_encode((string) $claim->serial_number, $jsonFlags) ?>;

        const lookupSerial = function() {
            const serial = $('#serial_number').val().trim();

            if (serial && serial !== lookedUpSerial) {
                lookedUpSerial = serial;
                $.getJSON('warranties/lookupSerial', { serial: serial, warranty_id: <?= (int) $claim->warranty_id ?> }, showLookup);
            }
        };

        // The dialog submits on the keyup of Enter: not after a scan, for a new line or to pick a suggestion
        $('#warranty_form').on('keyup', '#serial_number, textarea, .ui-autocomplete-input', function(event) {
            if (event.which === 13) {
                event.stopPropagation();
            }
        });

        $('#serial_number').on('keydown', function(event) {
            if (event.which === 13) {
                event.preventDefault();
                lookupSerial();
            }
        }).on('blur', lookupSerial);

        lookupSerial();

        $('#status').on('change', function() {
            if ($(this).val() === 'sent') {
                $('#received_date').val('');
            } else if (!$('#received_date').val()) {
                $('#received_date').val(<?= json_encode(to_datetime(time()), $jsonFlags) ?>);
            }
        });

        setTimeout(function() {
            $('#serial_number').focus().select();
        }, 200);

        $('#warranty_form').validate($.extend({
            submitHandler: function(form) {
                $(form).ajaxSubmit({
                    success: function(response) {
                        dialog_support.hide();
                        table_support.handle_submit('warranties', response);
                    },
                    dataType: 'json'
                });
            },

            errorLabelContainer: '#error_message_box',

            ignore: '',

            rules: {
                serial_number: 'required',
                supplier_id: 'required',
                sent_date: 'required',
                issue_description: 'required',
                status: 'required'
            },

            messages: {
                serial_number: <?= json_encode(lang('Warranties.serial_required'), $jsonFlags) ?>,
                supplier_id: <?= json_encode(lang('Warranties.supplier_required'), $jsonFlags) ?>,
                sent_date: <?= json_encode(lang('Warranties.date_invalid'), $jsonFlags) ?>,
                issue_description: <?= json_encode(lang('Warranties.issue_required'), $jsonFlags) ?>,
                status: <?= json_encode(lang('Warranties.status_required'), $jsonFlags) ?>
            }
        }, form_support.error));
    });
</script>
