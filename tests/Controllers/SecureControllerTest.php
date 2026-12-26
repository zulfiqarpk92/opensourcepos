<?php

declare(strict_types=1);

namespace Tests\Controllers;

use App\Controllers\Plugins;
use App\Controllers\Secure_Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Router\AutoRouterImproved;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Database;
use Config\Routing;
use ReflectionMethod;
use ReflectionNamedType;
use Tests\Support\DatabaseBootstrapTrait;

class SecureControllerTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use DatabaseBootstrapTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $seedOnce    = true;
    protected $refresh     = false;
    protected $namespace   = 'App';

    protected function setUp(): void
    {
        $this->resetDatabaseOnce();

        parent::setUp();
    }

    public function testConstruct_AddsListAndNewSubMenuForSalesAndReceivings(): void
    {
        $subMenus = $this->subMenusFor(['sales', 'receivings', 'items', 'reports_sales', 'reports_receivings']);

        $this->assertSame(['sales/manage', 'sales'], array_column($subMenus['sales'], 'url'));
        $this->assertSame(['receivings/manage', 'receivings'], array_column($subMenus['receivings'], 'url'));
        $this->assertSame(['Common.module_list', 'Common.create_new'], array_column($subMenus['sales'], 'label'));
        $this->assertSame([], $subMenus['items']);
    }

    public function testConstruct_OmitsSubMenuWithoutListGrant(): void
    {
        $subMenus = $this->subMenusFor(['sales', 'receivings', 'reports_receivings']);

        $this->assertSame([], $subMenus['sales']);
        $this->assertCount(2, $subMenus['receivings']);
    }

    public function testConstruct_RendersSubMenuInHeader(): void
    {
        $this->subMenusFor(['sales', 'reports_sales']);

        $this->assertMatchesRegularExpression('~class="menu-icon dropdown-toggle" data-toggle="dropdown".*<ul class="dropdown-menu">.*/sales/manage"~s', view('partial/header'));
    }

    public function testConstruct_ShowsSubMenuInShopLanguage(): void
    {
        service('language')->setLocale('ar-EG');
        $this->subMenusFor(['sales', 'reports_sales']);
        service('language')->setLocale('en');

        $this->assertMatchesRegularExpression('~/sales/manage">Sales List</a>~', view('partial/header'));
    }

    public function testGetConfig_IsNotDefinedOnSecureController(): void
    {
        $this->assertFalse(method_exists(Secure_Controller::class, 'getConfig'));
    }

    public function testGetConfig_IsNotAutoRoutedOnSubclassControllers(): void
    {
        $router = $this->createAutoRouter();

        $this->expectException(PageNotFoundException::class);
        $router->getRoute('home/config/company', 'get');
    }

    public function testGetConfig_PreservesPluginsConfigEndpoint(): void
    {
        $this->assertTrue(method_exists(Plugins::class, 'getConfig'));

        $method     = new ReflectionMethod(Plugins::class, 'getConfig');
        $returnType = $method->getReturnType();

        $this->assertInstanceOf(ReflectionNamedType::class, $returnType);
        $this->assertSame(ResponseInterface::class, $returnType->getName());

        $router = $this->createAutoRouter();
        [$directory, $controller, $methodName, $params] = $router->getRoute('plugins/config/mailchimp', 'get');

        $this->assertNull($directory);
        $this->assertSame('\\' . Plugins::class, $controller);
        $this->assertSame('getConfig', $methodName);
        $this->assertSame(['mailchimp'], $params);
    }

    /**
     * @return array<string, array> the sub-menu of each module in the menu of an employee with these grants
     */
    private function subMenusFor(array $permissionIds): array
    {
        $db = Database::connect();
        $db->table('people')->insert(['first_name' => 'Menu', 'last_name' => 'Tester', 'phone_number' => '', 'email' => '', 'address_1' => '', 'address_2' => '', 'city' => '', 'state' => '', 'zip' => '', 'country' => '', 'comments' => '']);
        $personId = (int) $db->insertID();
        $db->table('employees')->insert(['person_id' => $personId, 'username' => uniqid('menu'), 'password' => '', 'hash_version' => '2', 'deleted' => 0]);

        foreach (['home', ...$permissionIds] as $permissionId) {
            $db->table('grants')->insert(['permission_id' => $permissionId, 'person_id' => $personId, 'menu_group' => 'home']);
        }

        session()->set(['person_id' => $personId, 'menu_group' => 'home']);
        $controller = new class ('home') extends Secure_Controller {};

        return array_column($controller->global_view_data['allowed_modules'], 'sub_menu', 'module_id');
    }

    private function createAutoRouter(): AutoRouterImproved
    {
        $routing = config(Routing::class);

        return new AutoRouterImproved(
            [],
            $routing->defaultNamespace,
            $routing->defaultController,
            $routing->defaultMethod,
            $routing->translateURIDashes,
        );
    }
}
