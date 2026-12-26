<?php
/**
 * Company, title, date range and person at the top of a ledger or statement.
 *
 * @var string $title
 * @var string $startDate
 * @var string $endDate
 * @var object $person
 * @var string $personName
 * @var array  $config
 */

$contact = static fn (?string $phone, ?string $email): string => implode(' | ', array_filter([
    trim((string) $phone) === '' ? '' : lang('Common.phone_number') . ': ' . $phone,
    trim((string) $email) === '' ? '' : lang('Common.email') . ': ' . $email,
]));
$address = implode(', ', array_filter(array_map(
    static fn (?string $part): string => trim(html_entity_decode((string) $part, ENT_QUOTES | ENT_HTML5, 'UTF-8')),
    [$person->address_1, $person->address_2, $person->city, $person->state, $person->zip, $person->country]
)));
?>

<div class="text-center">
    <h3><?= esc($config['company']) ?></h3>
    <?php if (trim($config['tax_id'] ?? '') !== '') { ?>
        <div><strong><?= lang('Reports.vat') ?>:</strong> <?= esc($config['tax_id']) ?></div>
    <?php } ?>
    <div><?= nl2br(esc($config['address'])) ?></div>
    <div><?= esc($contact($config['phone'] ?? '', $config['email'] ?? '')) ?></div>
    <h4><?= esc($title) ?></h4>
    <div><?= esc(lang('Reports.statement_range', ['start' => to_date(strtotime($startDate)), 'end' => to_date(strtotime($endDate))])) ?></div>
</div>

<div>
    <strong><?= esc($personName) ?></strong>
    <div><?= esc($contact($person->phone_number, $person->email)) ?></div>
    <div><?= esc($address) ?></div>
</div>
