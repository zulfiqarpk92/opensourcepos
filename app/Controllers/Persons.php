<?php

namespace App\Controllers;

use App\Models\Person;
use CodeIgniter\HTTP\ResponseInterface;
use function Tamtamchik\NameCase\str_name_case;

abstract class Persons extends Secure_Controller
{
    protected Person $person;

    public function __construct(?string $module_id = null)
    {
        parent::__construct($module_id);

        $this->person = model(Person::class);
    }

    public function getIndex(): string
    {
        $data['table_headers'] = get_people_manage_table_headers();

        return view('people/manage', $data);
    }

    /**
     * Gives search suggestions based on what is being searched for
     */
    public function getSuggest(): ResponseInterface
    {
        $search = $this->request->getGet('term');
        $suggestions = $this->person->get_search_suggestions($search);

        return $this->response->setJSON($suggestions);
    }

    /**
     * Gets one row for a person manage table. This is called using AJAX to update one row.
     */
    public function getRow(int $row_id): ResponseInterface
    {
        $data_row = get_person_data_row($this->person->getInfo($row_id));

        return $this->response->setJSON($data_row);
    }

    /**
     * The posted starting balance for the database, or null when it is not a number.
     */
    protected function parsedInitBalance(): ?string
    {
        $raw = trim((string) $this->request->getPost('init_balance'));
        $parsed = $raw === '' ? 0.0 : parse_decimals($raw);

        return $parsed === false || !isDecimalText($raw) ? null : number_format((float) $parsed, 2, '.', '');
    }

    /**
     * Sorts rows by an amount the database cannot sort by, and returns the requested page.
     */
    protected function pageSortedByAmount(array $rows, string $column, ?string $order, int $limit, int $offset): array
    {
        $direction = strtolower((string) $order) === 'desc' ? -1 : 1;
        usort($rows, static fn (object $first, object $second): int => $direction * bccomp($first->{$column}, $second->{$column}, 2));

        return $limit > 0 ? array_slice($rows, $offset, $limit) : $rows;
    }

    /**
     * Capitalize segments of a name, and put the rest into lower case.
     * You can pass the characters you want to use as delimiters as exceptions.
     * The function supports UTF-8 strings
     *
     * Example:
     * i.e. <?php echo nameize("john o'grady-smith"); ?>
     *
     * returns John O'Grady-Smith
     */
    protected function nameize(string $input): string
    {
        $adjusted_name = str_name_case($input);

        return preg_replace_callback('/&[a-zA-Z0-9#]+;/', function ($matches) {
            return strtolower($matches[0]);
        }, $adjusted_name);
    }
}
