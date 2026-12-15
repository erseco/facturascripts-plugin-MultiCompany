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
use FacturaScripts\Core\Tools;
use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\Settings;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyDefaults;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyScope;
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

        $warehouse = new Almacen();
        self::assertNotEmpty(CompanyScope::whereFor($warehouse));

        $user = new \FacturaScripts\Dinamic\Model\User();
        self::assertSame([], CompanyScope::whereFor($user));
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

    public function testRequestDefaultsFollowActiveCompanyWithoutPersisting(): void
    {
        $first = $this->createCompany('MHA');
        $second = $this->createCompany('MHB');
        $this->createWarehouse($first);
        $this->createWarehouse($second);

        $originalId = Tools::settings('default', 'idempresa');
        $originalWarehouse = Tools::settings('default', 'codalmacen');
        $before = new Settings();
        $before->load('default');

        try {
            $expectedWarehouse = \FacturaScripts\Dinamic\Model\Almacen::findWhere([
                \FacturaScripts\Core\Where::eq('idempresa', $second->idempresa),
            ]);
            self::assertNotNull($expectedWarehouse);

            $this->useCompanyContext((int)$second->idempresa, 'tester', true);
            CompanyDefaults::apply();

            self::assertSame((int)$second->idempresa, (int)Tools::settings('default', 'idempresa'));
            self::assertSame($expectedWarehouse->codalmacen, Tools::settings('default', 'codalmacen'));

            $after = new Settings();
            $after->load('default');
            self::assertSame($before->codalmacen, $after->codalmacen, 'defaults must not be persisted');
        } finally {
            Tools::settingsSet('default', 'idempresa', $originalId);
            Tools::settingsSet('default', 'codalmacen', $originalWarehouse);
        }
    }

    public function testScopeIsDisabledWithoutContext(): void
    {
        self::assertFalse(CompanyScope::isEnabled());
        self::assertSame([], CompanyScope::whereFor(new Almacen()));
    }

    public function testApplyToViewWithoutContextDoesNothing(): void
    {
        $view = new ListView('ListAlmacen', 'Warehouses', 'FacturaScripts\\Dinamic\\Model\\Almacen', '');
        CompanyScope::applyToView($view);
        self::assertTrue(true);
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

    public function testUnsupportedModelIsDeniedToRestrictedUser(): void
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

        $this->expectException(KernelException::class);
        CompanyScope::prepareView($stub);
    }

    public function testIsExemptAndModelName(): void
    {
        self::assertTrue(CompanyScope::isExempt(null));
        self::assertTrue(CompanyScope::isExempt(new Empresa()));
        self::assertTrue(CompanyScope::isExempt(new \FacturaScripts\Dinamic\Model\Cliente()));
        self::assertFalse(CompanyScope::isExempt(new \FacturaScripts\Dinamic\Model\FacturaCliente()));
        self::assertSame('stdClass', CompanyScope::modelName(new \stdClass()));
    }

    private function createWarehouse(Empresa $company): Almacen
    {
        $warehouse = new Almacen();
        $warehouse->codalmacen = 'M' . random_int(100, 999);
        $warehouse->nombre = 'Scope warehouse ' . $company->idempresa;
        $warehouse->idempresa = $company->idempresa;
        self::assertTrue($warehouse->save());
        $this->cleanup[] = $warehouse;

        return $warehouse;
    }
}
