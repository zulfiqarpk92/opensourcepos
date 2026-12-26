<?php
/**
 * Date range, refresh and print buttons of a ledger or statement.
 *
 * @var string $route
 * @var string $startDate
 * @var string $endDate
 * @var object $person
 * @var string $personName
 */

$jsFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>

<div class="form-inline print_hide account-filter">
    <input type="text" id="daterangepicker" class="form-control input-sm">
    <button type="button" class="btn btn-primary btn-sm" id="account_refresh"><?= lang('Bootstrap_tables.refresh') ?></button>
    <button type="button" class="btn btn-default btn-sm" id="account_print"><span class="glyphicon glyphicon-print">&nbsp;</span><?= lang('Common.print') ?></button>
</div>

<script type="text/javascript">
    $(document).ready(function() {
        // Browsers suggest the page title as the name of a PDF
        document.title = <?= json_encode("{$personName} - {$startDate} - {$endDate}", $jsFlags) ?>;

        <?= view('partial/daterangepicker') ?>

        start_date = <?= json_encode($startDate, $jsFlags) ?>;
        end_date = <?= json_encode($endDate, $jsFlags) ?>;
        const picker = $('#daterangepicker').data('daterangepicker');
        picker.setStartDate(moment(start_date));
        picker.setEndDate(moment(end_date));

        $('#account_refresh').click(function() {
            window.location = [<?= json_encode(site_url($route), $jsFlags) ?>, start_date.substring(0, 10), end_date.substring(0, 10), <?= (int) $person->person_id ?>].join('/');
        });

        $('#account_print').click(function() {
            window.print();
        });
    });
</script>
