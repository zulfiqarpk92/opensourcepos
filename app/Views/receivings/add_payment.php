<?php
/**
 * @var object|null $receiving
 * @var string $controller_name
 */
?>

<div id="required_fields_message"><?= lang('Common.fields_required_message') ?></div>
<ul id="error_message_box" class="error_message_box"></ul>

<?php if ($receiving === null || (float) $receiving->balance <= 0.0) { ?>
    <div class="alert alert-info"><?= lang('Receivings.payment_not_due') ?></div>
<?php } elseif ((int) $receiving->supplier_id <= 0) { ?>
    <div class="alert alert-info"><?= lang('Receivings.payment_needs_supplier') ?></div>
<?php } else { ?>

<?= form_open("{$controller_name}/addPayment/{$receiving->receiving_id}", ['id' => 'payment_form', 'class' => 'form-horizontal']) ?>
    <fieldset id="receiving_payment_info">
        <?php foreach ([
            'Receivings.supplier' => $receiving->supplier,
            'Receivings.total'    => to_currency($receiving->total_amount),
            'Common.balance'      => to_currency($receiving->balance),
        ] as $label => $value) { ?>
            <div class="form-group form-group-sm">
                <?= form_label(lang($label), '', ['class' => 'control-label col-xs-3']) ?>
                <div class="col-xs-8 form-control-static"><?= esc($value) ?></div>
            </div>
        <?php } ?>

        <div class="form-group form-group-sm">
            <?= form_label(lang('Common.date'), 'payment_date', ['class' => 'required control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <?= form_input([
                    'name'  => 'payment_date',
                    'id'    => 'payment_date',
                    'class' => 'datetime form-control input-sm',
                    'value' => to_datetime(time()),
                ]) ?>
            </div>
        </div>

        <div class="form-group form-group-sm">
            <?= form_label(lang('Suppliers.amount'), 'amount_tendered', ['class' => 'required control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <?= form_input([
                    'name'  => 'amount_tendered',
                    'id'    => 'amount_tendered',
                    'class' => 'form-control input-sm',
                    'value' => to_currency_no_money($receiving->balance),
                ]) ?>
            </div>
        </div>

        <div class="form-group form-group-sm">
            <?= form_label(lang('Receivings.reference'), 'reference', ['class' => 'control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <?= form_input([
                    'name'      => 'reference',
                    'id'        => 'reference',
                    'class'     => 'form-control input-sm',
                    'maxlength' => '32',
                    'value'     => '',
                ]) ?>
            </div>
        </div>
    </fieldset>
<?= form_close() ?>

<script type="text/javascript">
    $(document).ready(function() {
        <?= view('partial/datepicker_locale') ?>

        $('#payment_form').validate($.extend({
            submitHandler: function(form) {
                $(form).ajaxSubmit({
                    success: function(response) {
                        dialog_support.hide();
                        table_support.handle_submit("<?= esc($controller_name) ?>", response);
                    },
                    dataType: 'json'
                });
            },

            errorLabelContainer: '#error_message_box',

            rules: {
                amount_tendered: 'required'
            },

            messages: {
                amount_tendered: "<?= lang('Suppliers.amount_required') ?>"
            }
        }, form_support.error));
    });
</script>

<?php } ?>
