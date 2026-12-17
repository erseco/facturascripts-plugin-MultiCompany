<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\DataSrc\Almacenes;
use FacturaScripts\Core\Lib\ExtendedController\ListView;
use FacturaScripts\Core\Session;
use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\Cuenta;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\FormatoDocumento;
use FacturaScripts\Dinamic\Model\Subcuenta;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyScope;
use FacturaScripts\Plugins\MultiCompany\Lib\ExportManager;
use FacturaScripts\Plugins\MultiCompany\Lib\MenuManager;
use FacturaScripts\Plugins\MultiCompany\Lib\Widget\WidgetSubcuenta;
use PHPUnit\Framework\TestCase;

/**
 * Options that name another company's records: list filters, the
 * sub-account picker of shared records and the print formats.
 */
final class CompanyOptionsTest extends TestCase
{
    use DocumentFixtures;
    use MultiCompanyFixtures;

    protected function setUp(): void
    {
        $this->setUpFixtures();
    }

    protected function tearDown(): void
    {
        Session::set('controllerName', '');
        $this->tearDownFixtures();
    }

    public function testListFiltersOfferOnlyTheActiveCompanysOptions(): void
    {
        [$own, $other] = [$this->createCompany('MOA'), $this->createCompany('MOB')];
        [$ownWarehouse, $otherWarehouse] = [$this->createWarehouse($own), $this->createWarehouse($other)];
        Almacenes::clear();

        $this->useCompanyContext((int)$own->idempresa, 'tester');
        Session::set('controllerName', 'ListFacturaCliente');
        $view = new ListView('ListFacturaCliente', 'invoices', 'FacturaScripts\\Dinamic\\Model\\FacturaCliente', '');
        $view->addFilterSelect('codalmacen', 'warehouse', 'codalmacen', Almacenes::codeModel());
        $view->addFilterSelect('idempresa', 'company', 'idempresa', [
            ['code' => (string)$own->idempresa, 'description' => $own->nombre],
            ['code' => (string)$other->idempresa, 'description' => $other->nombre],
        ]);
        $view->addFilterSelect('status', 'status', 'editable', ['1' => 'yes', '0' => 'no']);
        // ListProducto filters stock by stocks.codalmacen
        $view->addFilterSelect('stockalmacen', 'warehouse', 'stocks.codalmacen', Almacenes::codeModel());
        CompanyScope::prepareViews(['ListFacturaCliente' => $view], 'ListFacturaCliente');

        $warehouses = array_column(array_map('get_object_vars', $view->filters['codalmacen']->values), 'code');
        self::assertContains($ownWarehouse->codalmacen, $warehouses);
        self::assertNotContains($otherWarehouse->codalmacen, $warehouses);
        $stock = array_column(array_map('get_object_vars', $view->filters['stockalmacen']->values), 'code');
        self::assertContains($ownWarehouse->codalmacen, $stock);
        self::assertNotContains($otherWarehouse->codalmacen, $stock);
        self::assertSame([(string)$own->idempresa], array_column($view->filters['idempresa']->values, 'code'));
        // filters on other fields are untouched
        self::assertCount(2, $view->filters['status']->values);

        // administrative pages stay global
        Session::set('controllerName', 'ListUser');
        $admin = new ListView('ListUser', 'customers', 'FacturaScripts\\Dinamic\\Model\\Cliente', '');
        $admin->addFilterSelect('codalmacen', 'warehouse', 'codalmacen', Almacenes::codeModel());
        CompanyScope::prepareViews(['ListUser' => $admin], 'ListUser');
        $all = array_column(array_map('get_object_vars', $admin->filters['codalmacen']->values), 'code');
        self::assertContains($otherWarehouse->codalmacen, $all);
    }

    public function testSubaccountPickerSearchesOnlyTheActiveCompanysYears(): void
    {
        [$own, $other] = [$this->createCompany('MOC'), $this->createCompany('MOD')];
        $ownYear = $this->createExerciseWithSubaccount($own, 'Own picker subaccount');
        $otherYear = $this->createExerciseWithSubaccount($other, 'Other picker subaccount');

        $widget = new WidgetSubcuenta(['children' => [], 'fieldname' => 'codsubcuenta', 'type' => 'subcuenta']);
        CompanyContext::withoutContext(function () use ($widget, $otherYear) {
            // without a company context the core behaviour is kept
            self::assertNotEmpty($widget->subcuentas('', $otherYear->codejercicio));
        });

        $this->useCompanyContext((int)$own->idempresa, 'tester');
        self::assertSame([], $widget->subcuentas('', $otherYear->codejercicio));
        $found = $widget->subcuentas('picker', $ownYear->codejercicio);
        self::assertSame(['Own picker subaccount'], array_column($found, 'descripcion'));

        // the selected code is repeated in every fiscal year: only the active company's one is loaded
        $widget->setCustomValue('5700000001');
        foreach ($widget->subcuentas('', $ownYear->codejercicio) as $subaccount) {
            self::assertSame($ownYear->codejercicio, $subaccount->codejercicio);
        }

        $filter = (new \ReflectionMethod($widget, 'renderExerciseFilter'))->invoke($widget);
        self::assertStringContainsString($ownYear->codejercicio, $filter);
        self::assertStringNotContainsString($otherYear->codejercicio, $filter);
        self::assertStringNotContainsString('optgroup', $filter);
    }

    public function testPrintFormatsAreTheActiveCompanysOnly(): void
    {
        [$own, $other] = [$this->createCompany('MOE'), $this->createCompany('MOF')];
        $ownFormat = $this->createFormat($own);
        $otherFormat = $this->createFormat($other);
        $manager = new ExportManager();
        $model = new \FacturaScripts\Dinamic\Model\FacturaCliente();

        $ids = static fn (array $formats) => array_map(static fn ($format) => (int)$format->id, $formats);
        CompanyContext::withoutContext(function () use ($manager, $model, $ids, $otherFormat) {
            self::assertContains((int)$otherFormat->id, $ids($manager->getFormats($model)));
        });

        $this->useCompanyContext((int)$own->idempresa, 'tester');
        $formats = $ids($manager->getFormats($model));
        self::assertContains((int)$ownFormat->id, $formats);
        self::assertNotContains((int)$otherFormat->id, $formats);
    }

    /** The menu, and whatever reads it, leaves out the pages a restricted user would be denied. */
    public function testMenuOffersOnlyPagesTheUserCanOpen(): void
    {
        $company = $this->createCompany('MOG');
        $pages = ['ListFacturaCliente', 'ListCliente', 'ListUser', 'EditSettings', 'MegaSearch'];
        $user = $this->createFullAccessUser([(int)$company->idempresa], $pages);
        $access = new \ReflectionMethod(MenuManager::class, 'getUserAccess');

        $offered = $access->invoke(new MenuManager(), $user);
        self::assertContains('ListFacturaCliente', $offered);
        self::assertContains('ListCliente', $offered);
        foreach (['ListUser', 'EditSettings', 'MegaSearch'] as $page) {
            self::assertNotContains($page, $offered, $page . ' is denied by MultiCompany');
        }

        $admin = $this->createAdminUser();
        self::assertSame(
            (new \ReflectionMethod(\FacturaScripts\Core\Lib\MenuManager::class, 'getUserAccess'))
                ->invoke(new \FacturaScripts\Core\Lib\MenuManager(), $admin),
            $access->invoke(new MenuManager(), $admin)
        );
    }

    private function createExerciseWithSubaccount(Empresa $company, string $description): Ejercicio
    {
        $year = 2060;
        while (null !== Ejercicio::findWhere([\FacturaScripts\Core\Where::eq('fechainicio', $year . '-01-01')])) {
            $year++;
        }
        $exercise = new Ejercicio();
        $exercise->codejercicio = $this->freeCode(Ejercicio::class, 'O', 3);
        $exercise->nombre = $description . ' year';
        $exercise->idempresa = $company->idempresa;
        $exercise->fechainicio = $year . '-01-01';
        $exercise->fechafin = $year . '-12-31';
        $exercise->longsubcuenta = 10;
        self::assertTrue($exercise->save());

        $account = new Cuenta();
        $account->codcuenta = '57';
        $account->codejercicio = $exercise->codejercicio;
        $account->descripcion = $description . ' account';
        self::assertTrue($account->save());
        $subaccount = new Subcuenta();
        $subaccount->codcuenta = '57';
        $subaccount->codejercicio = $exercise->codejercicio;
        $subaccount->codsubcuenta = '5700000001';
        $subaccount->descripcion = $description;
        self::assertTrue($subaccount->save());
        array_push($this->cleanup, $exercise, $account, $subaccount);

        return $exercise;
    }

    private function createFormat(Empresa $company): FormatoDocumento
    {
        $format = new FormatoDocumento();
        $format->nombre = 'Options format ' . $company->idempresa;
        $format->titulo = 'Options format';
        $format->idempresa = $company->idempresa;
        self::assertTrue($format->save());
        $this->cleanup[] = $format;

        return $format;
    }

    private function createWarehouse(Empresa $company): Almacen
    {
        $warehouse = new Almacen();
        $warehouse->codalmacen = $this->freeCode(Almacen::class, 'O', 3);
        $warehouse->nombre = 'Options warehouse ' . $company->idempresa;
        $warehouse->idempresa = $company->idempresa;
        self::assertTrue($warehouse->save());
        $this->cleanup[] = $warehouse;

        return $warehouse;
    }
}
