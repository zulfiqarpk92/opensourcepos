<?php
/**
 * @var string $controller_name
 * @var object $person_info
 * @var string $created_at
 * @var string $creator
 * @var array  $payment_headers
 * @var array  $payments
 * @var string $balance
 */
$is_saved = (int) $person_info->person_id > 0;
?>

<style>
    @media (min-width: 768px) {
        .modal-dlg .modal-dialog {
            width: 750px !important;
        }
    }
</style>

<div id="required_fields_message"><?= lang('Common.fields_required_message') ?></div>
<ul id="error_message_box" class="error_message_box"></ul>

<?= form_open("labors/save/{$person_info->person_id}", ['id' => 'labor_form', 'class' => 'form-horizontal']) ?>
    <?php if ($is_saved) { ?>
        <ul class="nav nav-tabs nav-justified" data-tabs="tabs">
            <li class="active" role="presentation">
                <a data-toggle="tab" href="#labor_basic_info"><?= lang('Labors.basic_information') ?></a>
            </li>
            <li role="presentation">
                <a data-toggle="tab" href="#labor_payments"><?= lang('Labors.transactions') ?></a>
            </li>
        </ul>
    <?php } ?>

    <div class="tab-content">
        <div class="tab-pane fade in active" id="labor_basic_info">
            <fieldset>
                <?= view('people/form_basic_info') ?>

                <?php foreach (['Common.date' => $created_at, 'Labors.employee' => html_entity_decode($creator, ENT_QUOTES | ENT_HTML5, 'UTF-8')] as $label => $value) { ?>
                    <div class="form-group form-group-sm">
                        <?= form_label(lang($label), '', ['class' => 'control-label col-xs-3']) ?>
                        <div class="col-xs-8 form-control-static"><?= esc($value) ?></div>
                    </div>
                <?php } ?>
            </fieldset>
        </div>

        <?php if ($is_saved) { ?>
            <div class="tab-pane" id="labor_payments">
                <table class="table table-bordered table-striped table-condensed">
                    <thead>
                        <tr>
                            <?php foreach ($payment_headers as $header) { ?>
                                <th><?= esc($header) ?></th>
                            <?php } ?>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
                <h3><?= lang('Common.balance') ?>: <span id="labor_balance"></span></h3>
            </div>
        <?php } ?>
    </div>
<?= form_close() ?>

<script type="text/javascript">
    $(document).ready(function() {
        const showLedger = function(ledger) {
            const rows = ledger.payments.map(function(payment) {
                const row = $('<tr>');

                <?= json_encode(array_keys($payment_headers)) ?>.forEach(function(column) {
                    row.append($('<td>').text(payment[column]));
                });

                const action = $('<td>').appendTo(row);

                if (payment.id) {
                    $('<button type="button" class="btn btn-link btn-xs remove-payment"><span class="glyphicon glyphicon-trash text-danger"></span></button>')
                        .data('payment-id', payment.id)
                        .appendTo(action);
                }

                return row;
            });

            $('#labor_payments tbody').empty().append(rows);
            $('#labor_balance').text(ledger.balance);
        };

        <?php if ($is_saved) { ?>
            showLedger(<?= json_encode(['payments' => $payments, 'balance' => $balance], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
        <?php } ?>

        $('#labor_payments').on('click', '.remove-payment', function() {
            if (confirm(<?= json_encode(lang('Labors.confirm_delete_payment'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)) {
                $.post('labors/removePayment/' + $(this).data('payment-id'), {}, function(response) {
                    $.notify(response.message, { type: response.success ? 'success' : 'danger' });

                    if (response.success) {
                        showLedger(response);
                        table_support.refresh();
                    }
                }, 'json');
            }
        });

        $('label[for="last_name"]').removeClass('required text-danger');

        $('#labor_form').validate($.extend({
            submitHandler: function(form) {
                $(form).ajaxSubmit({
                    success: function(response) {
                        dialog_support.hide();
                        table_support.handle_submit('labors', response);
                    },
                    dataType: 'json'
                });
            },

            errorLabelContainer: '#error_message_box',

            rules: {
                first_name: 'required',
                email: {
                    email: true,
                    remote: {
                        url: 'labors/checkEmail',
                        type: 'POST',
                        data: {
                            person_id: '<?= (int) $person_info->person_id ?: '' ?>'
                        }
                    }
                }
            },

            messages: {
                first_name: <?= json_encode(lang('Common.first_name_required'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                email: {
                    email: <?= json_encode(lang('Common.email_invalid_format'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                    remote: <?= json_encode(lang('Labors.email_duplicate'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
                }
            }
        }, form_support.error));
    });
</script>
