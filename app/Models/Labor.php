<?php

namespace App\Models;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\ResultInterface;
use Config\OSPOS;

/**
 * A person the shop pays for labor work.
 */
class Labor extends Person
{
    protected $table            = 'labors';
    protected $primaryKey       = 'person_id';
    protected $useAutoIncrement = false;
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'person_id',
        'created_at',
        'employee_id',
        'deleted',
    ];

    public function exists(int $person_id): bool
    {
        return $this->laborBuilder()->where('labors.person_id', $person_id)->countAllResults() === 1;
    }

    public function get_total_rows(): int
    {
        return $this->db->table('labors')->where('deleted', 0)->countAllResults();
    }

    public function get_all(int $limit = 0, int $offset = 0): ResultInterface
    {
        $builder = $this->laborBuilder()->where('labors.deleted', 0)->orderBy('last_name', 'asc');

        if ($limit > 0) {
            $builder->limit($limit, $offset);
        }

        return $builder->get();
    }

    public function getInfo(?int $person_id): object
    {
        $labor = $this->laborBuilder()->where('labors.person_id', $person_id)->get()->getRow();

        if ($labor !== null) {
            return $labor;
        }

        $labor = parent::getInfo(NEW_ENTRY);

        foreach ($this->db->getFieldNames('labors') as $field) {
            $labor->{$field} = '';
        }

        return $labor;
    }

    public function check_email_exists(string $email, string $laborId = ''): bool
    {
        if ($email === '') {
            return false;
        }

        $builder = $this->laborBuilder()->where(['people.email' => $email, 'labors.deleted' => 0]);

        if ($laborId !== '') {
            $builder->where('labors.person_id !=', (int) $laborId);
        }

        return $builder->countAllResults() > 0;
    }

    public function saveLabor(array &$personData, array &$laborData, int $laborId = NEW_ENTRY): bool
    {
        // The id of another person, such as an employee, must not be overwritten
        if ($laborId !== NEW_ENTRY && !$this->exists($laborId)) {
            return false;
        }

        $this->db->transStart();
        $isSaved = parent::save_value($personData, $laborId === NEW_ENTRY ? NEW_ENTRY : $laborId);

        if ($isSaved && $laborId === NEW_ENTRY) {
            $laborData['person_id'] = $personData['person_id'];
            $isSaved = $this->db->table('labors')->insert($laborData);
        }

        $this->db->transComplete();

        return $isSaved && $this->db->transStatus();
    }

    public function delete($laborId = null, bool $purge = false): bool
    {
        $this->db->transStart();

        if ((bool) (config(OSPOS::class)->settings['enforce_privacy'] ?? false) && $this->exists((int) $laborId)) {
            $this->db->table('people')->where('person_id', $laborId)->update([
                'first_name'   => $laborId,
                'last_name'    => $laborId,
                'phone_number' => '',
                'email'        => '',
                'gender'       => null,
                'address_1'    => '',
                'address_2'    => '',
                'city'         => '',
                'state'        => '',
                'zip'          => '',
                'country'      => '',
                'comments'     => '',
            ]);
        }

        $this->db->table('labors')->where('person_id', $laborId)->update(['deleted' => 1]);
        $this->db->transComplete();

        return $this->db->transStatus();
    }

    public function delete_list(array $person_ids): bool
    {
        if ($person_ids === []) {
            return false;
        }

        foreach ($person_ids as $laborId) {
            if (!$this->delete((int) $laborId)) {
                return false;
            }
        }

        return true;
    }

    public function get_search_suggestions(string $search, int $limit = 25, bool $unique = false): array
    {
        $suggestions = [];

        foreach ($this->searchBuilder($search, !$unique)->orderBy('last_name', 'asc')->limit($limit)->get()->getResult() as $labor) {
            $phone = (string) $labor->phone_number === '' ? '' : " [{$labor->phone_number}]";
            $suggestions[] = ['value' => $labor->person_id, 'label' => trim("{$labor->first_name} {$labor->last_name}") . $phone];
        }

        return $suggestions;
    }

    public function get_found_rows(string $search): int
    {
        return $this->searchBuilder($search)->countAllResults();
    }

    public function search(string $search, ?int $rows = 25, ?int $limit_from = 0, ?string $sort = 'last_name', ?string $order = 'asc', ?bool $count_only = false)
    {
        if ($count_only) {
            return $this->get_found_rows($search);
        }

        $builder = $this->searchBuilder($search)->orderBy($sort ?? 'last_name', strtolower((string) $order) === 'desc' ? 'DESC' : 'ASC');

        if (($rows ?? 25) > 0) {
            $builder->limit($rows ?? 25, $limit_from ?? 0);
        }

        return $builder->get();
    }

    private function laborBuilder(): BaseBuilder
    {
        return $this->db->table('labors')->join('people', 'people.person_id = labors.person_id');
    }

    private function searchBuilder(string $search, bool $matchesContacts = true): BaseBuilder
    {
        $builder = $this->laborBuilder()
            ->where('labors.deleted', 0)
            ->groupStart()
            ->like('first_name', $search)
            ->orLike('last_name', $search)
            ->orLike('CONCAT(first_name, " ", last_name)', $search);

        if ($matchesContacts) {
            $builder->orLike('email', $search)->orLike('phone_number', $search);
        }

        return $builder->groupEnd();
    }
}
