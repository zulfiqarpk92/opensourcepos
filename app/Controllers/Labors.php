<?php

namespace App\Controllers;

use App\Models\Labor;
use App\Models\Labor_payment;
use CodeIgniter\HTTP\ResponseInterface;
use Config\OSPOS;

class Labors extends Persons
{
    private Labor $labor;
    private Labor_payment $laborPayment;
    private array $config;

    public function __construct()
    {
        parent::__construct('labors');

        $this->labor        = model(Labor::class);
        $this->laborPayment = model(Labor_payment::class);
        $this->config       = config(OSPOS::class)->settings;
    }

    public function getIndex(): string
    {
        return view('people/manage', ['table_headers' => get_labor_manage_table_headers()]);
    }

    public function getRow(int $row_id): ResponseInterface
    {
        $labor = $this->labor->getInfo($row_id);

        if ((int) $labor->person_id !== $row_id) {
            return $this->response->setStatusCode(404)->setJSON([]);
        }

        $this->attachTotals([$labor]);

        return $this->response->setJSON(get_labor_data_row($labor));
    }

    public function getSearch(): ResponseInterface
    {
        $search = (string) $this->request->getGet('search');
        $limit  = (int) $this->request->getGet('limit', FILTER_SANITIZE_NUMBER_INT);
        $offset = (int) $this->request->getGet('offset', FILTER_SANITIZE_NUMBER_INT);
        $sort   = $this->sanitizeSortColumn(person_headers(), $this->request->getGet('sort', FILTER_SANITIZE_FULL_SPECIAL_CHARS), 'people.person_id');
        $order  = $this->request->getGet('order', FILTER_SANITIZE_FULL_SPECIAL_CHARS);

        $labors = $this->labor->search($search, $limit, $offset, $sort, $order)->getResult();
        $this->attachTotals($labors);

        return $this->response->setJSON([
            'total' => $this->labor->get_found_rows($search),
            'rows'  => array_map(get_labor_data_row(...), $labors),
        ]);
    }

    public function getSuggest(): ResponseInterface
    {
        return $this->response->setJSON($this->labor->get_search_suggestions((string) $this->request->getGet('term')));
    }

    public function getView(int $laborId = NEW_ENTRY): string
    {
        $labor   = $this->labor->getInfo($laborId);
        $isNew   = (int) $labor->person_id <= 0;
        $creator = $isNew ? $this->employee->get_logged_in_employee_info() : $this->employee->getInfo((int) $labor->employee_id);
        $ledger  = $isNew ? ['payments' => [], 'balance' => ''] : $this->getLedger($laborId);

        return view('labors/form', [
            'person_info'     => $labor,
            'created_at'      => to_datetime($isNew ? time() : strtotime($labor->created_at)),
            'creator'         => trim("{$creator->first_name} {$creator->last_name}"),
            'payment_headers' => [
                'payment_time' => lang('Labors.payment_time'),
                'credit'       => lang('Labors.credit'),
                'debit'        => lang('Labors.debit'),
                'reference'    => lang('Labors.reference'),
                'comments'     => lang('Common.comments'),
            ],
            'payments' => $ledger['payments'],
            'balance'  => $ledger['balance'],
        ]);
    }

    public function postSave(int $laborId = NEW_ENTRY): ResponseInterface
    {
        $personData = [
            'first_name' => $this->nameize(trim((string) $this->request->getPost('first_name', FILTER_SANITIZE_FULL_SPECIAL_CHARS))),
            'last_name'  => $this->nameize(trim((string) $this->request->getPost('last_name', FILTER_SANITIZE_FULL_SPECIAL_CHARS))),
            'gender'     => $this->request->getPost('gender', FILTER_SANITIZE_NUMBER_INT),
            'email'      => strtolower((string) $this->request->getPost('email', FILTER_SANITIZE_EMAIL)),
        ];

        foreach (['phone_number', 'address_1', 'address_2', 'city', 'state', 'zip', 'country', 'comments'] as $field) {
            $personData[$field] = (string) $this->request->getPost($field, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        }

        $isNew     = $laborId === NEW_ENTRY;
        $laborData = $isNew ? ['created_at' => date('Y-m-d H:i:s'), 'employee_id' => (int) $this->session->get('person_id')] : [];
        $isSaved   = $personData['first_name'] !== ''
            && !$this->labor->check_email_exists($personData['email'], $isNew ? '' : (string) $laborId)
            && $this->labor->saveLabor($personData, $laborData, $laborId);
        $message = match (true) {
            !$isSaved => 'Labors.error_adding_updating',
            $isNew    => 'Labors.successful_adding',
            default   => 'Labors.successful_updating',
        };

        return $this->response->setJSON([
            'success' => $isSaved,
            'message' => lang($message) . ' ' . $this->displayName($personData['first_name'] . ' ' . $personData['last_name']),
            'id'      => match (true) {
                !$isSaved => NEW_ENTRY,
                $isNew    => $laborData['person_id'],
                default   => $laborId,
            },
        ]);
    }

    /**
     * Tells the form's email check whether the address is free.
     */
    public function postCheckEmail(): ResponseInterface
    {
        $email   = strtolower((string) $this->request->getPost('email', FILTER_SANITIZE_EMAIL));
        $laborId = (string) $this->request->getPost('person_id', FILTER_SANITIZE_NUMBER_INT);

        return $this->response->setJSON(!$this->labor->check_email_exists($email, $laborId) ? 'true' : 'false');
    }

    public function postDelete(): ResponseInterface
    {
        $laborIds = array_values(array_filter(array_map('intval', (array) $this->request->getPost('ids')), static fn (int $id): bool => $id > 0));

        if (!$this->labor->delete_list($laborIds)) {
            return $this->response->setJSON(['success' => false, 'message' => lang('Labors.cannot_be_deleted')]);
        }

        return $this->response->setJSON([
            'success' => true,
            'message' => lang('Labors.successful_deleted') . ' ' . count($laborIds) . ' ' . lang('Labors.one_or_multiple'),
        ]);
    }

    public function getAddPayment(int $laborId = NEW_ENTRY): string
    {
        return view('labors/add_payment', ['person_info' => $this->labor->getInfo($laborId)]);
    }

    public function postAddPayment(int $laborId = NEW_ENTRY): ResponseInterface
    {
        $labor        = $this->labor->getInfo($laborId);
        $parsedAmount = parse_decimals((string) $this->request->getPost('amount_tendered'));
        $amount       = number_format((float) $parsedAmount, 2, '.', '');
        $date         = date_create_from_format($this->config['dateformat'] . ' ' . $this->config['timeformat'], (string) $this->request->getPost('payment_date'));
        $reference    = trim((string) $this->request->getPost('reference'));
        $isValid      = (int) $labor->person_id > 0 && (int) $labor->deleted === 0
            && $parsedAmount !== false && bccomp($amount, '0', 2) > 0
            && $date !== false && mb_strlen($reference) <= 32;

        $isSaved = $isValid && $this->laborPayment->insertPayment([
            'labor_id'     => $laborId,
            'credit'       => $this->request->getPost('credit') === '1' ? 1 : 0,
            'amount'       => $amount,
            'payment_date' => $date->format('Y-m-d H:i:s'),
            'reference'    => $reference,
            'comments'     => (string) $this->request->getPost('comments'),
        ]) !== false;

        return $this->response->setJSON([
            'success' => $isSaved,
            'message' => lang($isSaved ? 'Labors.successful_adding_payment' : 'Labors.error_adding_payment') . ' ' . $this->displayName((string) $labor->first_name),
            'id'      => $laborId,
        ]);
    }

    public function postRemovePayment(int $paymentId = 0): ResponseInterface
    {
        $payment = $this->laborPayment->getPayment($paymentId);

        if ($payment === null || !$this->laborPayment->deletePayment($paymentId)) {
            return $this->response->setJSON(['success' => false, 'message' => lang('Labors.error_deleting_payment')]);
        }

        return $this->response->setJSON(['success' => true, 'message' => lang('Labors.successful_deleting_payment')] + $this->getLedger((int) $payment['labor_id']));
    }

    /**
     * @return array{payments: list<array<string, string>>, balance: string}
     */
    private function getLedger(int $laborId): array
    {
        $totals   = ['credit' => '0', 'debit' => '0'];
        $payments = [];

        foreach ($this->laborPayment->getByLabor($laborId) as $payment) {
            $side          = (int) $payment['credit'] === 1 ? 'credit' : 'debit';
            $totals[$side] = bcadd($totals[$side], $payment['amount'], 2);
            $payments[]    = [
                'id'           => $payment['payment_id'],
                'payment_time' => to_datetime(strtotime($payment['payment_date'])),
                'credit'       => $side === 'credit' ? to_currency($payment['amount']) : '',
                'debit'        => $side === 'debit' ? to_currency($payment['amount']) : '',
                'reference'    => (string) $payment['reference'],
                'comments'     => (string) $payment['comments'],
            ];
        }

        $payments[] = [
            'id'           => '',
            'payment_time' => lang('Common.total'),
            'credit'       => to_currency($totals['credit']),
            'debit'        => to_currency($totals['debit']),
            'reference'    => '',
            'comments'     => '',
        ];

        return ['payments' => $payments, 'balance' => to_currency(bcsub($totals['credit'], $totals['debit'], 2))];
    }

    private function attachTotals(array $labors): void
    {
        $totals = $this->laborPayment->totalsByLabors(array_column($labors, 'person_id'));

        foreach ($labors as $labor) {
            $labor->total   = $totals[(int) $labor->person_id]['credit'] ?? '0';
            $labor->paid    = $totals[(int) $labor->person_id]['debit'] ?? '0';
            $labor->balance = bcsub($labor->total, $labor->paid, 2);
        }
    }

    private function displayName(string $name): string
    {
        return esc(html_entity_decode(trim($name), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
