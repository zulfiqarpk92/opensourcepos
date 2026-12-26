<?php

namespace App\Controllers;

use App\Models\Customer;
use App\Models\Item;
use App\Models\Supplier;
use App\Models\Warranty;
use CodeIgniter\HTTP\ResponseInterface;
use Config\OSPOS;
use DateTime;

class Warranties extends Secure_Controller
{
    private Warranty $warranty;
    private array $config;

    public function __construct()
    {
        parent::__construct('warranties');

        $this->warranty = model(Warranty::class);
        $this->config   = config(OSPOS::class)->settings;
    }

    public function getIndex(): string
    {
        return view('warranties/manage', [
            'table_headers' => getWarrantiesManageTableHeaders(),
            'statuses'      => $this->warranty->getStatuses(),
            'suppliers'     => ['' => lang('Warranties.all_suppliers')] + model(Supplier::class)->getCompanyNames(),
        ]);
    }

    public function getSearch(): ResponseInterface
    {
        $search = (string) $this->request->getGet('search');
        $limit = (int) $this->request->getGet('limit', FILTER_SANITIZE_NUMBER_INT);
        $offset = (int) $this->request->getGet('offset', FILTER_SANITIZE_NUMBER_INT);
        $sort = $this->sanitizeSortColumn(warrantyHeaders(), $this->request->getGet('sort', FILTER_SANITIZE_FULL_SPECIAL_CHARS), 'warranty_id');
        $order = (string) $this->request->getGet('order', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        $filters = [
            'start_date'  => (string) $this->request->getGet('start_date', FILTER_SANITIZE_FULL_SPECIAL_CHARS),
            'end_date'    => (string) $this->request->getGet('end_date', FILTER_SANITIZE_FULL_SPECIAL_CHARS),
            'statuses'    => array_values(array_intersect((array) $this->request->getGet('filters'), array_keys($this->warranty->getStatuses()))),
            'supplier_id' => (int) $this->request->getGet('supplier_id', FILTER_SANITIZE_NUMBER_INT),
        ];

        return $this->response->setJSON([
            'total' => $this->warranty->getFoundRows($search, $filters),
            'rows'  => array_map(getWarrantyDataRow(...), $this->warranty->search($search, $filters, $limit, $offset, $sort, $order)->getResult()),
        ]);
    }

    public function getRow(int $warrantyId): ResponseInterface
    {
        $claim = $this->warranty->getInfo($warrantyId);

        return $claim === null
            ? $this->response->setStatusCode(404)->setJSON([])
            : $this->response->setJSON(getWarrantyDataRow($claim));
    }

    public function getView(int $warrantyId = NEW_ENTRY): ResponseInterface|string
    {
        $claim = $warrantyId === NEW_ENTRY ? $this->warranty->getEmpty() : $this->warranty->getInfo($warrantyId);

        if ($claim === null) {
            return $this->response->setStatusCode(404)->setBody(lang('Warranties.not_found'));
        }

        $serialNumber = trim((string) $this->request->getGet('serial'));

        if ($warrantyId === NEW_ENTRY && $serialNumber !== '') {
            $claim->serial_number = $serialNumber;

            foreach ((array) $this->warranty->lookupSaleBySerial($serialNumber) as $field => $value) {
                $claim->{$field} = $value;
            }
        }

        return view('warranties/form', [
            'claim'         => $claim,
            'customer_name' => $this->plainName($claim->customer_first_name, $claim->customer_last_name),
            'supplier_name' => $this->plainName($claim->supplier_name),
            'statuses'      => $this->warranty->getStatuses(),
        ]);
    }

    /**
     * Finds the sale and the open claim of a serial number. Used in app/Views/warranties/form.php and manage.php
     */
    public function getLookupSerial(): ResponseInterface
    {
        $serialNumber = trim((string) $this->request->getGet('serial'));

        if ($serialNumber === '') {
            return $this->response->setJSON(['success' => false, 'sale' => null, 'open_claim' => null]);
        }

        $sale = $this->warranty->lookupSaleBySerial($serialNumber);
        $openClaim = $this->warranty->getOpenBySerial($serialNumber, (int) $this->request->getGet('warranty_id', FILTER_SANITIZE_NUMBER_INT));

        return $this->response->setJSON([
            'success' => true,
            'sale'    => $sale === null ? null : [
                'sale_id'       => $sale->sale_id,
                'item_id'       => $sale->item_id,
                'item_name'     => $sale->item_name,
                'customer_id'   => $sale->customer_id,
                'customer_name' => $this->plainName($sale->customer_first_name, $sale->customer_last_name),
                'supplier_id'   => $sale->supplier_id,
                'supplier_name' => $this->plainName($sale->supplier_name),
            ],
            'open_claim' => $openClaim === null ? null : [
                'warranty_id' => $openClaim->warranty_id,
                'message'     => $this->openClaimMessage($openClaim),
            ],
        ]);
    }

    public function postSave(int $warrantyId = NEW_ENTRY): ResponseInterface
    {
        $isNew = $warrantyId === NEW_ENTRY;
        $stored = $isNew ? null : $this->warranty->getInfo($warrantyId);

        if (!$isNew && $stored === null) {
            return $this->saveFailure(lang('Warranties.not_found'), $warrantyId);
        }

        $invalid = $this->validateClaim($warrantyId);

        if ($invalid !== null) {
            return $invalid;
        }

        $supplierId = (int) $this->request->getPost('supplier_id');

        if (!model(Supplier::class)->exists($supplierId)) {
            return $this->saveFailure(lang('Warranties.supplier_required'), $warrantyId);
        }

        $serialNumber = trim((string) $this->request->getPost('serial_number'));
        $status = (string) $this->request->getPost('status');
        $sentDate = $this->parseDate((string) $this->request->getPost('sent_date'), $stored?->sent_date ?? date('Y-m-d H:i:s'));
        $isOpen = $status === Warranty::STATUS_SENT;
        $isReceivedNow = !$isOpen && ($stored === null || $stored->status === Warranty::STATUS_SENT);
        $receivedDate = $isOpen ? null : $this->parseDate(
            (string) $this->request->getPost('received_date'),
            $isReceivedNow ? date('Y-m-d H:i:s') : $stored->received_date
        );

        if ($sentDate === false || $receivedDate === false) {
            return $this->saveFailure(lang('Warranties.date_invalid'), $warrantyId);
        }

        // The date filter of the list ends today, so a later claim could not be found again
        if ($sentDate > date('Y-m-d 23:59:59')) {
            return $this->saveFailure(lang('Warranties.sent_date_future'), $warrantyId);
        }

        if ($isOpen && trim((string) $this->request->getPost('received_date')) !== '') {
            return $this->saveFailure(lang('Warranties.received_needs_status'), $warrantyId);
        }

        $customerId = (int) $this->request->getPost('customer_id');
        $hasCustomer = $customerId > 0 && model(Customer::class)->exists($customerId);

        if (!$hasCustomer && trim((string) $this->request->getPost('customer_name')) !== '') {
            return $this->saveFailure(lang('Warranties.customer_unknown'), $warrantyId);
        }

        $openClaim = $isOpen || $isNew ? $this->warranty->getOpenBySerial($serialNumber, $warrantyId) : null;

        if ($openClaim !== null) {
            return $this->saveFailure($this->openClaimMessage($openClaim), $warrantyId);
        }

        $employeeId = (int) $this->session->get('person_id');
        $claim = $this->claimedItem($stored) + [
            'serial_number'     => $serialNumber,
            'customer_id'       => $hasCustomer ? $customerId : null,
            'sale_id'           => (int) $this->request->getPost('sale_id') ?: null,
            'supplier_id'       => $supplierId,
            'sent_date'         => $sentDate,
            'received_date'     => $receivedDate,
            'status'            => $status,
            'issue_description' => trim((string) $this->request->getPost('issue_description')),
            'claim_reference'   => trim((string) $this->request->getPost('claim_reference')) ?: null,
            'resolution_notes'  => trim((string) $this->request->getPost('resolution_notes')) ?: null,
            'additional_cost'   => number_format((float) parse_decimals((string) $this->request->getPost('additional_cost')), 2, '.', ''),
        ];

        if ($isNew) {
            $claim['employee_id'] = $employeeId;
        }

        if ($isOpen || $isReceivedNow) {
            $claim['received_employee_id'] = $isOpen ? null : $employeeId;
        }

        if (!$this->warranty->saveValue($claim, $warrantyId)) {
            return $this->saveFailure(lang('Warranties.error_adding_updating'), $warrantyId);
        }

        return $this->response->setJSON([
            'success' => true,
            'message' => lang($isNew ? 'Warranties.successful_adding' : 'Warranties.successful_updating') . ' ' . esc($serialNumber),
            'id'      => $isNew ? $claim['warranty_id'] : $warrantyId,
        ]);
    }

    public function postDelete(): ResponseInterface
    {
        $warrantyIds = array_values(array_filter(array_map('intval', (array) $this->request->getPost('ids')), static fn (int $id): bool => $id > 0));

        if (!$this->warranty->deleteList($warrantyIds)) {
            return $this->response->setJSON(['success' => false, 'message' => lang('Warranties.cannot_be_deleted')]);
        }

        return $this->response->setJSON([
            'success' => true,
            'message' => lang('Warranties.successful_deleted') . ' ' . count($warrantyIds) . ' ' . lang('Warranties.one_or_multiple'),
            'ids'     => $warrantyIds,
        ]);
    }

    private function validateClaim(int $warrantyId): ?ResponseInterface
    {
        $tooLong = lang('Warranties.text_too_long');

        return $this->validateFields([
            'serial_number'     => 'trim|required|max_length[64]',
            'supplier_id'       => 'required|is_natural_no_zero',
            'issue_description' => 'trim|required|max_length[16000]',
            'status'            => 'required|in_list[' . implode(',', array_keys($this->warranty->getStatuses())) . ']',
            'claim_reference'   => 'permit_empty|max_length[64]',
            'item_name'         => 'permit_empty|max_length[255]',
            'resolution_notes'  => 'permit_empty|max_length[16000]',
            'additional_cost'   => 'permit_empty|nonNegativeDecimal',
        ], [
            'serial_number'     => ['required' => lang('Warranties.serial_required'), 'max_length' => $tooLong],
            'supplier_id'       => ['required' => lang('Warranties.supplier_required'), 'is_natural_no_zero' => lang('Warranties.supplier_required')],
            'issue_description' => ['required' => lang('Warranties.issue_required'), 'max_length' => $tooLong],
            'status'            => ['required' => lang('Warranties.status_required'), 'in_list' => lang('Warranties.status_required')],
            'claim_reference'   => ['max_length' => $tooLong],
            'item_name'         => ['max_length' => $tooLong],
            'resolution_notes'  => ['max_length' => $tooLong],
            'additional_cost'   => ['nonNegativeDecimal' => lang('Warranties.additional_cost_invalid')],
        ], $warrantyId);
    }

    /**
     * The claimed item: a stored item keeps its own name, anything else is free text.
     *
     * @return array{item_id: int|null, item_name: string|null}
     */
    private function claimedItem(?object $stored): array
    {
        $itemId = (int) $this->request->getPost('item_id');

        if ($itemId > 0 && $itemId === (int) $stored?->item_id) {
            return ['item_id' => $itemId, 'item_name' => $stored->item_name];
        }

        if ($itemId > 0 && model(Item::class)->exists($itemId)) {
            return ['item_id' => $itemId, 'item_name' => model(Item::class)->getInfo($itemId)->name];
        }

        return ['item_id' => null, 'item_name' => trim((string) $this->request->getPost('item_name')) ?: null];
    }

    private function parseDate(string $date, ?string $default): false|string|null
    {
        if (trim($date) === '') {
            return $default;
        }

        $parsed = DateTime::createFromFormat($this->config['dateformat'] . ' ' . $this->config['timeformat'], trim($date))
            ?: DateTime::createFromFormat('!' . $this->config['dateformat'], trim($date));

        return $parsed === false ? false : $parsed->format('Y-m-d H:i:s');
    }

    private function openClaimMessage(object $openClaim): string
    {
        return lang('Warranties.error_open_exists', ['warranty_id' => (string) $openClaim->warranty_id]);
    }

    private function saveFailure(string $message, int $warrantyId): ResponseInterface
    {
        return $this->response->setJSON(['success' => false, 'message' => $message, 'id' => $warrantyId]);
    }

    private function plainName(?string ...$parts): string
    {
        return html_entity_decode(trim(implode(' ', $parts)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
