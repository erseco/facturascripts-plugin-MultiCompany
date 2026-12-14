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
use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\Empresa;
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
        CompanyScope::applyToView(new \stdClass(), 'ListAlmacen', $view);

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
        CompanyScope::applyToView(new \stdClass(), 'EditAlmacen', $view);
    }

    public function testEditViewOfActiveCompanyIsAllowed(): void
    {
        $company = $this->createCompany('MIE');
        $warehouse = $this->createWarehouse($company);

        $this->useCompanyContext((int)$company->idempresa, 'tester', true);
        $view = new EditView('EditAlmacen', 'Warehouse', 'FacturaScripts\\Dinamic\\Model\\Almacen', '');
        $view->model->load($warehouse->codalmacen);

        CompanyScope::applyToView(new \stdClass(), 'EditAlmacen', $view);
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

    public function testScopeIsDisabledWithoutContext(): void
    {
        self::assertFalse(CompanyScope::isEnabled());
        self::assertSame([], CompanyScope::whereFor(new Almacen()));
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
