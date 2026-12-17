<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\CodeModel;
use FacturaScripts\Dinamic\Model\Empresa;
use PHPUnit\Framework\TestCase;

final class CodeModelScopeTest extends TestCase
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

    public function testNonAdminOnlySeesActiveCompanyValues(): void
    {
        $first = $this->createCompany('MKA');
        $second = $this->createCompany('MKB');
        $warehouseFirst = $this->createWarehouse($first);
        $warehouseSecond = $this->createWarehouse($second);

        $this->useCompanyContext((int)$second->idempresa, 'tester', false);
        \FacturaScripts\Core\Session::set('controllerName', 'EditFacturaCliente');
        $values = CodeModel::all('almacenes', 'codalmacen', 'nombre', false);
        $codes = array_map(static function ($item) {
            return $item->code;
        }, $values);

        self::assertContains($warehouseSecond->codalmacen, $codes);
        self::assertNotContains($warehouseFirst->codalmacen, $codes);

        $selected = (new CodeModel())->get('almacenes', 'codalmacen', $warehouseFirst->codalmacen, 'nombre');
        self::assertSame('', $selected->code);

        $selected = (new CodeModel())->get('almacenes', 'codalmacen', $warehouseSecond->codalmacen, 'nombre');
        self::assertSame($warehouseSecond->codalmacen, $selected->code);
    }

    public function testAdminKeepsGlobalValues(): void
    {
        $admin = $this->createAdminUser();
        $first = $this->createCompany('MKC');
        $second = $this->createCompany('MKD');
        $warehouseFirst = $this->createWarehouse($first);
        $warehouseSecond = $this->createWarehouse($second);

        $this->loginAs($admin);
        $this->useCompanyContext((int)$second->idempresa, $admin->nick, true);
        \FacturaScripts\Core\Session::set('controllerName', 'EditUser');
        $values = CodeModel::all('almacenes', 'codalmacen', 'nombre', false);
        $codes = array_map(static function ($item) {
            return $item->code;
        }, $values);

        self::assertContains($warehouseFirst->codalmacen, $codes);
        self::assertContains($warehouseSecond->codalmacen, $codes);
    }

    public function testAdminIsScopedInsideBusinessControllers(): void
    {
        $admin = $this->createAdminUser();
        $first = $this->createCompany('MKF');
        $second = $this->createCompany('MKG');
        $warehouseFirst = $this->createWarehouse($first);
        $warehouseSecond = $this->createWarehouse($second);

        $this->loginAs($admin);
        $this->useCompanyContext((int)$second->idempresa, $admin->nick, true);
        \FacturaScripts\Core\Session::set('controllerName', 'EditFacturaCliente');

        $values = CodeModel::all('almacenes', 'codalmacen', 'nombre', false);
        $codes = array_map(static function ($item) {
            return $item->code;
        }, $values);

        self::assertContains($warehouseSecond->codalmacen, $codes);
        self::assertNotContains($warehouseFirst->codalmacen, $codes);
    }

    public function testCompanyListHoldsOnlyTheActiveCompany(): void
    {
        $company = $this->createCompany('MKE');
        $this->createCompany('MKF');
        $this->useCompanyContext((int)$company->idempresa, 'tester', false);

        // a business form only offers the active company, so new records start there
        \FacturaScripts\Core\Session::set('controllerName', 'EditAlmacen');
        $values = CodeModel::all('empresas', 'idempresa', 'nombre', false);
        self::assertSame([(string)$company->idempresa], array_map(static fn ($row) => (string)$row->code, $values));

        // the company administration stays global
        \FacturaScripts\Core\Session::set('controllerName', 'ListEmpresa');
        self::assertGreaterThan(1, count(CodeModel::all('empresas', 'idempresa', 'nombre', false)));
    }

    private function createWarehouse(Empresa $company): Almacen
    {
        $warehouse = new Almacen();
        // a random code may already exist: saving it again would move that warehouse
        do {
            $warehouse->codalmacen = 'K' . random_int(100, 999);
        } while (null !== Almacen::find($warehouse->codalmacen));
        $warehouse->nombre = 'CodeModel warehouse ' . $company->idempresa;
        $warehouse->idempresa = $company->idempresa;
        self::assertTrue($warehouse->save());
        $this->cleanup[] = $warehouse;

        return $warehouse;
    }
}
