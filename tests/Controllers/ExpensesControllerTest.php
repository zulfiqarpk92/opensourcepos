<?php

namespace Tests\Controllers;

use App\Models\Expense;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\OSPOS;
use Tests\Support\DatabaseBootstrapTrait;
use Tests\Support\EmployeeFixtureTrait;
use Tests\Support\ExpenseFixtureTrait;

class ExpensesControllerTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use DatabaseBootstrapTrait;
    use FeatureTestTrait;
    use EmployeeFixtureTrait;
    use ExpenseFixtureTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $refresh     = false;
    protected $namespace   = 'App';

    protected function setUp(): void
    {
        $this->resetDatabaseOnce();

        parent::setUp();

        config(OSPOS::class)->update_settings();
    }

    public function testPostSave_PersistsMonthlyFlag(): void
    {
        $employeeId = $this->createEmployee(grants: [['permission_id' => 'expenses', 'menu_group' => 'office'], ['permission_id' => 'expenses_categories', 'menu_group' => 'office']]);
        $categoryId = $this->createExpenseCategory();
        $expenseId = $this->createExpense($employeeId, $categoryId);
        $settings = config(OSPOS::class)->settings;
        $fields = [
            'date' => date($settings['dateformat'] . ' ' . $settings['timeformat']), 'supplier_id' => '', 'supplier_tax_code' => '', 'amount' => '10', 'tax_amount' => '0',
            'payment_type' => 'Cash', 'expense_category_id' => (string) $categoryId, 'description' => '',
        ];
        $this->withSession(['person_id' => $employeeId, 'menu_group' => 'office']);

        $form = $this->get("/expenses/view/{$expenseId}")->getBody();
        $this->assertStringContainsString('id="is_monthly"', $form);
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*name="is_monthly"[^>]*checked/', $form);

        $saved = json_decode((string) $this->post("/expenses/save/{$expenseId}", $fields + ['is_monthly' => '1'])->getJSON(), true);
        $this->assertTrue($saved['success']);
        $this->assertSame(1, (int) model(Expense::class)->get_info($expenseId)->is_monthly);
        $this->assertMatchesRegularExpression('/<input[^>]*name="is_monthly"[^>]*checked/', $this->get("/expenses/view/{$expenseId}")->getBody());

        $this->post("/expenses/save/{$expenseId}", $fields)->assertStatus(200);
        $this->assertSame(0, (int) model(Expense::class)->get_info($expenseId)->is_monthly);
    }
}
