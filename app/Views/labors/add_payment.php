<?php
/**
 * @var string $controller_name
 * @var object $person_info
 */
?>

<div id="required_fields_message"><?= lang('Common.fields_required_message') ?></div>
<ul id="error_message_box" class="error_message_box"></ul>

<?= form_open("{$controller_name}/addPayment/{$person_info->person_id}", ['id' => 'payment_form', 'class' => 'form-horizontal']) ?>
    <fieldset id="labor_payment_info">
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
            <?= form_label(lang('Labors.credit'), 'credit', ['class' => 'control-label col-xs-3']) ?>
            <div class="col-xs-1">
                <?= form_checkbox(['name' => 'credit', 'id' => 'credit', 'value' => 1, 'checked' => true]) ?>
            </div>
        </div>

        <div class="form-group form-group-sm">
            <?= form_label(lang('Labors.amount'), 'amount_tendered', ['class' => 'required control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <?= form_input([
                    'name'  => 'amount_tendered',
                    'id'    => 'amount_tendered',
                    'class' => 'form-control input-sm',
                    'value' => '0',
                ]) ?>
            </div>
        </div>

        <div class="form-group form-group-sm">
            <?= form_label(lang('Labors.reference'), 'reference', ['class' => 'control-label col-xs-3']) ?>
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

        <div class="form-group form-group-sm">
            <?= form_label(lang('Common.comments'), 'comments', ['class' => 'control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <?= form_textarea([
                    'name'  => 'comments',
                    'id'    => 'comments',
                    'class' => 'form-control input-sm',
                    'value' => '',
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
                amount_tendered: <?= json_encode(lang('Labors.amount_required'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
            }
        }, form_support.error));
    });
</script>
