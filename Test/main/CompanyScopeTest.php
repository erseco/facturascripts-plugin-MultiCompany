<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\KernelException;
use FacturaScripts\Core\Lib\ExtendedController\EditView;
use FacturaScripts\Core\Lib\ExtendedController\ListView;
use FacturaScripts\Core\Lib\Widget\RowActions;
use FacturaScripts\Core\Lib\Widget\RowFooter;
use FacturaScripts\Core\Tools;
use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\Settings;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyScope;
use FacturaScripts\Plugins\MultiCompany\Lib\OwnershipRegistry;
use PHPUnit\Framework\TestCase;

final class CompanyScopeTest extends TestCase
{
    use MultiCompanyFixtures;

    protected function setUp(): void
    {
        $this->setUpFixtures();
    }

    protected function tearDown(): void
    {
        $this->tearDownFixtures();
    }

    public function testListIsFilteredByActiveCompany(): void
    {
        $first = $this->createCompany('MIA');
        $second = $this->createCompany('MIB');
        $warehouseFirst = $this->createWarehouse($first);
        $warehouseSecond = $this->createWarehouse($second);

        $this->useCompanyContext((int)$second->idempresa, 'tester', true);
        $view = new ListView('ListAlmacen', 'Warehouses', 'FacturaScripts\\Dinamic\\Model\\Almacen', '');
        $view->loadData();
        CompanyScope::applyToView($view);

        $codes = array_map(static function ($model) {
            return $model->codalmacen;
        }, $view->cursor);

        self::assertContains($warehouseSecond->codalmacen, $codes);
        self::assertNotContains($warehouseFirst->codalmacen, $codes);
    }

    public function testEditViewOfAnotherCompanyIsRejected(): void
    {
        $first = $this->createCompany('MIC');
        $second = $this->createCompany('MID');
        $warehouse = $this->createWarehouse($first);

        $this->useCompanyContext((int)$second->idempresa, 'tester', true);
        $view = new EditView('EditAlmacen', 'Warehouse', 'FacturaScripts\\Dinamic\\Model\\Almacen', '');
        $view->model->load($warehouse->codalmacen);

        $this->expectException(KernelException::class);
        CompanyScope::applyToView($view);
    }

    public function testEditViewOfActiveCompanyIsAllowed(): void
    {
        $company = $this->createCompany('MIE');
        $warehouse = $this->createWarehouse($company);

        $this->useCompanyContext((int)$company->idempresa, 'tester', true);
        $view = new EditView('EditAlmacen', 'Warehouse', 'FacturaScripts\\Dinamic\\Model\\Almacen', '');
        $view->model->load($warehouse->codalmacen);

        CompanyScope::applyToView($view);
        self::assertTrue($view->model->exists());
    }

    public function testWhereForCompanyOwnedModel(): void
    {
        $company = $this->createCompany('MIF');
        $this->useCompanyContext((int)$company->idempresa, 'tester', true);

        self::assertNotEmpty(OwnershipRegistry::companyWhere('Almacen', (int)$company->idempresa));
        self::assertSame([], OwnershipRegistry::companyWhere('User', (int)$company->idempresa));
    }

    public function testEditListViewKeepsParentFilterAndAddsCompany(): void
    {
        $company = $this->createCompany('MIG');
        $this->useCompanyContext((int)$company->idempresa, 'tester', true);

        $view = new \FacturaScripts\Core\Lib\ExtendedController\EditListView(
            'ListWarehouses',
            'Warehouses',
            'FacturaScripts\\Dinamic\\Model\\Almacen',
            ''
        );
        $view->where = [\FacturaScripts\Core\Where::eq('nombre', 'no-match-parent')];
        CompanyScope::applyToView($view);

        $fields = array_map(static function ($where) {
            return $where->fields;
        }, $view->where);
        self::assertContains('nombre', $fields);
        self::assertContains('idempresa', $fields);
    }

    public function testStockJoinIsLimitedToCompanyWarehouses(): void
    {
        $company = $this->createCompany('MIH');
        $this->createWarehouse($company);
        $this->useCompanyContext((int)$company->idempresa, 'tester', true);

        $view = new class (
            'ListStock',
            'Stock',
            'FacturaScripts\\Dinamic\\Model\\Join\\StockProducto',
            ''
        ) extends ListView {
            public function loadData($code = '', $where = [], $order = [], $offset = -1, $limit = -1)
            {
                $this->where = array_merge($this->where, $where);
            }
        };

        CompanyScope::applyToView($view);

        self::assertNotEmpty($view->where);
        self::assertSame('codalmacen', $view->where[0]->fields);
    }

    public function testWarehouseStockIsAvailableWithoutGlobalVariantTotals(): void
    {
        $company = $this->createCompany('MSJ');
        $this->useCompanyContext((int)$company->idempresa, 'tester', false);
        $stock = new ListView('ListStock', 'Stock', \FacturaScripts\Dinamic\Model\Join\StockProducto::class, '');
        $model = \FacturaScripts\Dinamic\Model\Join\VarianteProducto::class;
        $variants = new ListView('ListVariante', 'Variants', $model, '');
        $variants->addFilterNumber('min-stock', 'stock', 'variantes.stockfis', '>=')
            ->addFilterNumber('min-price', 'price', 'variantes.precio', '>=')
            ->addOrderBy(['variantes.precio'], 'price')
            ->addOrderBy(['variantes.stockfis'], 'stock');
        CompanyScope::prepareViews(['ListStock' => $stock, 'ListVariante' => $variants], 'ListStock');
        self::assertSame('codalmacen', $stock->where[0]->fields);
        self::assertArrayNotHasKey('min-stock', $variants->filters);
        self::assertArrayHasKey('min-price', $variants->filters);
        foreach ($variants->orderOptions as $option) {
            self::assertNotContains('variantes.stockfis', $option['fields']);
        }
    }

    public function testRequestDefaultsFollowActiveCompanyWithoutPersisting(): void
    {
        $first = $this->createCompany('MHA');
        $second = $this->createCompany('MHB');
        $before = new Settings();
        $before->load('default');
        $this->useCompanyContext((int)$second->idempresa, 'tester', true);
        $invoice = new FacturaCliente();
        self::assertSame((int)$second->idempresa, (int)$invoice->idempresa);
        self::assertNotNull($invoice->codalmacen);
        self::assertNotNull($invoice->codpago);
        $user = new \FacturaScripts\Dinamic\Model\User();
        $user->nick = 'tester';
        $user->idempresa = $first->idempresa;
        $user->codalmacen = Almacen::allWhereEq('idempresa', $first->idempresa)[0]->codalmacen;
        $warehouse = $invoice->codalmacen;
        self::assertTrue($invoice->setAuthor($user));
        self::assertSame($warehouse, $invoice->codalmacen);
        self::assertSame((int)$second->idempresa, (int)$invoice->idempresa);
        $customer = new \FacturaScripts\Dinamic\Model\Cliente();
        $customer->codpago = 'foreign';
        $payment = $invoice->codpago;
        $invoice->setSubject($customer);
        self::assertSame($payment, $invoice->codpago);
        Tools::settingsSet('MultiCompany', 'demo_enabled', Tools::settings('MultiCompany', 'demo_enabled', false));
        self::assertTrue(Tools::settingsSave());
        $after = new Settings();
        $after->load('default');
        foreach (['idempresa', 'codalmacen', 'codpago'] as $key) {
            self::assertSame($before->{$key}, $after->{$key});
        }
        $this->useCompanyContext((int)$first->idempresa, 'tester', true);
        self::assertNotSame($invoice->codalmacen, (new FacturaCliente())->codalmacen);
    }

    public function testScopeIsDisabledWithoutContext(): void
    {
        self::assertFalse(CompanyScope::isEnabled());
    }

    public function testApplyToViewWithoutContextDoesNothing(): void
    {
        $view = new ListView('ListAlmacen', 'Warehouses', 'FacturaScripts\\Dinamic\\Model\\Almacen', '');
        $where = $view->where;
        $settings = $view->settings;
        CompanyScope::prepareViews(['ListAlmacen' => $view], 'ListAlmacen');
        CompanyScope::applyToView($view);
        self::assertSame($where, $view->where);
        self::assertSame($settings, $view->settings);
    }

    public function testSharedMasterDataIsLabelled(): void
    {
        $company = $this->createCompany('MSL');
        $this->useCompanyContext((int)$company->idempresa, 'tester', false);
        $customers = new ListView('ListCliente', 'customers', 'FacturaScripts\\Dinamic\\Model\\Cliente', '');
        $invoices = new ListView('Invoices', 'invoices', 'FacturaScripts\\Dinamic\\Model\\FacturaCliente', '');
        $label = ' · ' . Tools::trans('multicompany-catalog-company');
        self::assertSame($label, CompanyScope::sharedDataLabel(['ListCliente' => $customers, 'Invoices' => $invoices]));
        self::assertSame(
            ' · ' . Tools::trans('multicompany-catalog-full'),
            CompanyScope::sharedDataLabel(['ListCliente' => $customers], true)
        );

        // company-owned data is not labelled as shared
        self::assertSame('', CompanyScope::sharedDataLabel(['Invoices' => $invoices, 'ListCliente' => $customers]));
    }

    public function testAdminOnlyButtonsAreRemovedForRestrictedUsers(): void
    {
        $company = $this->createCompany('MJB');
        $view = static function (): object {
            $row = new class {
                protected $children = [
                    ['action' => 'look-for-gaps'],
                    [
                        'action' => 'export',
                        'children' => [['action' => 'generate-accounting-entries'], ['action' => 'x']],
                    ],
                ];

                public function actions(): array
                {
                    return $this->children;
                }
            };

            return new class ($row) {
                public $model = null;
                public $settings = [];
                private $row;

                public function __construct(object $row)
                {
                    $this->row = $row;
                }

                public function getRow(string $type): ?object
                {
                    return 'actions' === $type ? $this->row : null;
                }
            };
        };

        $this->useCompanyContext((int)$company->idempresa, 'tester', true);
        $admin = $view();
        CompanyScope::prepareViews(['main' => $admin], 'main');
        self::assertCount(2, $admin->getRow('actions')->actions());

        $this->useCompanyContext((int)$company->idempresa, 'tester', false);
        $restricted = $view();
        CompanyScope::prepareViews(['main' => $restricted], 'main');
        self::assertSame(
            [1 => ['action' => 'export', 'children' => [1 => ['action' => 'x']]]],
            $restricted->getRow('actions')->actions()
        );
    }

    public function testNativeHeaderAndFooterFilterOnlyTheRestrictedActions(): void
    {
        $company = $this->createCompany('MRC');
        $group = ['tag' => 'group', 'name' => 'tools', 'children' => [
            ['tag' => 'button', 'action' => 'generate-accounting-entries'],
            ['tag' => 'button', 'action' => 'mc-keep'],
        ]];
        foreach ([true, false] as $admin) {
            $this->useCompanyContext((int)$company->idempresa, 'tester', $admin);
            $view = new class ('ListAlmacen', 'Warehouses', Almacen::class, '') extends ListView {
                public function setRows(array $rows): void
                {
                    $this->rows = $rows;
                }
            };
            $view->setRows([
                'actions' => new RowActions(['children' => [$group]]),
                'footer' => new RowFooter(['children' => [$group]]),
            ]);
            CompanyScope::prepareViews(['main' => $view], 'main');
            foreach ([$view->getRow('actions')->render(), $view->getRow('footer')->render('main')] as $html) {
                self::assertStringContainsString('mc-keep', $html);
                self::assertSame($admin, str_contains($html, 'generate-accounting-entries'));
            }
        }
    }

    public function testPrepareViewBranches(): void
    {
        // without context nothing is prepared
        $view = new ListView('ListAlmacen', 'Warehouses', 'FacturaScripts\\Dinamic\\Model\\Almacen', '');
        CompanyScope::prepareView($view);

        $company = $this->createCompany('MJA');
        $this->useCompanyContext((int)$company->idempresa, 'tester', false);

        // edit and edit-list views are handled after loading
        CompanyScope::prepareView(
            new EditView('EditAlmacen', 'Warehouse', 'FacturaScripts\\Dinamic\\Model\\Almacen', '')
        );
        CompanyScope::prepareView(new \FacturaScripts\Core\Lib\ExtendedController\EditListView(
            'ListWarehouses',
            'Warehouses',
            'FacturaScripts\\Dinamic\\Model\\Almacen',
            ''
        ));

        // shared and already-parent-filtered join models are skipped
        foreach (['Cliente', 'VarianteProducto', 'PartidaAsiento'] as $modelName) {
            $stub = new \stdClass();
            $stub->model = new class ($modelName) {
                private $name;

                public function __construct(string $name)
                {
                    $this->name = $name;
                }

                public function modelClassName(): string
                {
                    return $this->name;
                }
            };
            CompanyScope::prepareView($stub);
        }

        self::assertTrue(true);
    }

    public function testUnsupportedModelIsHiddenFromRestrictedUser(): void
    {
        $company = $this->createCompany('MJB');
        $this->useCompanyContext((int)$company->idempresa, 'tester', false);

        $stub = new \stdClass();
        $stub->model = new class () {
            public function modelClassName(): string
            {
                return 'MadeUpModel';
            }
        };

        self::assertFalse(CompanyScope::prepareView($stub));

        // a request for the hidden tab is rejected before any query
        $stub->settings = ['active' => true];
        $this->expectException(KernelException::class);
        CompanyScope::prepareViews(['MadeUpTab' => $stub], 'MadeUpTab');
    }

    public function testAdministrativeListsAreHiddenFromRestrictedUser(): void
    {
        $company = $this->createCompany('MJA');
        $this->useCompanyContext((int)$company->idempresa, 'tester', false);

        // emails sent to a shared customer can be about another company's documents
        $emails = new ListView('ListEmailSent', 'emails', 'FacturaScripts\\Dinamic\\Model\\EmailSent', '');
        $log = new ListView('ListLogMessage', 'log', 'FacturaScripts\\Dinamic\\Model\\LogMessage', '');
        self::assertFalse(CompanyScope::prepareView($emails));
        self::assertFalse(CompanyScope::prepareView($log));

        // the user's own profile form stays available, and only that one
        $profile = new EditView('EditUser', 'user', 'FacturaScripts\\Dinamic\\Model\\User', '');
        self::assertTrue(CompanyScope::prepareView($profile));
        $profile->model->nick = 'tester';
        CompanyScope::applyToView($profile);
        $settings = new EditView('EditSettings', 'settings', 'FacturaScripts\\Dinamic\\Model\\Settings', '');
        self::assertFalse(CompanyScope::prepareView($settings));
        $email = new EditView('EditEmailSent', 'email', 'FacturaScripts\\Dinamic\\Model\\EmailSent', '');
        self::assertFalse(CompanyScope::prepareView($email));
        $someoneElse = new EditView('EditUser', 'user', 'FacturaScripts\\Dinamic\\Model\\User', '');
        $someoneElse->model->nick = 'admin';
        try {
            CompanyScope::applyToView($someoneElse);
            self::fail('another user\'s profile was shown');
        } catch (KernelException $exception) {
            $this->addToAssertionCount(1);
        }

        $this->useCompanyContext((int)$company->idempresa, 'admin', true);
        $emails = new ListView('ListEmailSent', 'emails', 'FacturaScripts\\Dinamic\\Model\\EmailSent', '');
        self::assertTrue(CompanyScope::prepareView($emails));
    }

    public function testHiddenViewIsEmptiedAfterLoading(): void
    {
        $company = $this->createCompany('MJH');
        $this->useCompanyContext((int)$company->idempresa, 'tester', false);
        $stub = $this->aggregateView('MadeUpModel');
        $stub->cursor = ['row'];
        $stub->count = 1;

        CompanyScope::applyToView($stub);
        self::assertSame([], $stub->cursor);
        self::assertSame(0, $stub->count);
        self::assertFalse($stub->settings['active']);
    }

    /** Issue #1, finding 6: global totals are hidden from restricted users and labelled for administrators. */
    public function testGlobalAggregatesOfSharedRecords(): void
    {
        $company = $this->createCompany('MJG');

        $this->useCompanyContext((int)$company->idempresa, 'tester', false);
        $restricted = $this->aggregateView('Cliente');
        CompanyScope::prepareViews(['ListCliente' => $restricted], 'ListCliente');
        self::assertSame(['current-risk'], $restricted->disabled);
        self::assertArrayNotHasKey('riesgoalcanzado', $restricted->filters);
        self::assertArrayHasKey('nombre', $restricted->filters);
        self::assertSame([1], array_keys($restricted->orderOptions));

        $this->useCompanyContext((int)$company->idempresa, 'admin', true);
        $admin = $this->aggregateView('Cliente');
        CompanyScope::prepareViews(['ListCliente' => $admin], 'ListCliente');
        self::assertSame([], $admin->disabled);
        self::assertSame('multicompany-global-current-risk', $admin->column->title);
        self::assertArrayHasKey('riesgoalcanzado', $admin->filters);
    }

    /** Edit views have no filters: hiding the totals must not create dynamic properties (PHP 8.2+). */
    public function testGlobalAggregatesOfEditViews(): void
    {
        $company = $this->createCompany('MJV');
        $this->useCompanyContext((int)$company->idempresa, 'tester', false);
        $view = new EditView('EditCliente', 'Customer', 'FacturaScripts\\Dinamic\\Model\\Cliente', '');

        CompanyScope::prepareViews(['EditCliente' => $view], 'EditCliente');
        self::assertFalse(property_exists($view, 'filters'));
    }

    public function testExerciseOfAnotherCompanyIsRejected(): void
    {
        $company = $this->createCompany('MJE');
        $exercise = \FacturaScripts\Dinamic\Model\Ejercicio::findWhere([
            \FacturaScripts\Core\Where::notEq('idempresa', $company->idempresa),
        ]);
        self::assertNotNull($exercise);

        $this->expectException(KernelException::class);
        CompanyScope::assertExercise($exercise->codejercicio, (int)$company->idempresa);
    }

    public function testModelName(): void
    {
        self::assertSame('stdClass', CompanyScope::modelName(new \stdClass()));
    }

    private function aggregateView(string $modelName): object
    {
        $view = new class ($modelName) {
            public $column;
            public $count = 0;
            public $cursor = [];
            public $disabled = [];
            public $filters = ['nombre' => true, 'riesgoalcanzado' => true];
            public $model;
            public $orderOptions = [['fields' => ['riesgoalcanzado']], ['fields' => ['nombre']]];
            public $settings = ['active' => true];
            public $where = [];

            public function __construct(string $modelName)
            {
                $this->column = new \stdClass();
                $this->column->title = 'current-risk';
                $this->model = new class ($modelName) {
                    private $name;

                    public function __construct(string $name)
                    {
                        $this->name = $name;
                    }

                    public function modelClassName(): string
                    {
                        return $this->name;
                    }
                };
            }

            public function columnForName(string $name)
            {
                return 'current-risk' === $name ? $this->column : null;
            }

            public function disableColumn(string $name): void
            {
                $this->disabled[] = $name;
            }
        };

        return $view;
    }

    private function createWarehouse(Empresa $company): Almacen
    {
        $warehouse = new Almacen();
        do {
            $warehouse->codalmacen = 'M' . random_int(100, 999);
        } while (null !== Almacen::find($warehouse->codalmacen));
        $warehouse->nombre = 'Scope warehouse ' . $company->idempresa;
        $warehouse->idempresa = $company->idempresa;
        self::assertTrue($warehouse->save());
        $this->cleanup[] = $warehouse;

        return $warehouse;
    }
}
