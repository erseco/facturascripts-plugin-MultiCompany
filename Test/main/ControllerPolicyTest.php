<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Plugins\MultiCompany\Lib\ActionPolicy;
use FacturaScripts\Plugins\MultiCompany\Lib\ControllerPolicy;
use FacturaScripts\Plugins\MultiCompany\Lib\OwnershipRegistry;
use FacturaScripts\Plugins\MultiCompany\Lib\PluginState;
use PHPUnit\Framework\TestCase;

final class ControllerPolicyTest extends TestCase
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

    public function testControllerPolicies(): void
    {
        self::assertSame(ControllerPolicy::COMPANY, ControllerPolicy::policyFor('EditFacturaCliente'));
        self::assertSame(ControllerPolicy::COMPANY, ControllerPolicy::policyFor('ListAsiento'));
        self::assertSame(ControllerPolicy::SHARED, ControllerPolicy::policyFor('ListCliente'));
        self::assertSame(ControllerPolicy::SHARED, ControllerPolicy::policyFor('EditProducto'));
        self::assertSame(ControllerPolicy::SHARED, ControllerPolicy::policyFor('EditUser'));
        self::assertSame(ControllerPolicy::ADMIN, ControllerPolicy::policyFor('ListUser'));
        self::assertSame(ControllerPolicy::ADMIN, ControllerPolicy::policyFor('Dashboard'));
        self::assertSame(ControllerPolicy::PUBLIC, ControllerPolicy::policyFor('SelectCompany'));
        // grouping documents is checked record by record, not reserved to administrators
        self::assertSame(ControllerPolicy::COMPANY, ControllerPolicy::policyFor('DocumentStitcher'));
        self::assertSame(ControllerPolicy::UNSUPPORTED, ControllerPolicy::policyFor('MadeUpThirdPartyController'));
    }

    public function testRegistrationExtendsTheRegistry(): void
    {
        ControllerPolicy::register('MadeUpThirdPartyController', ControllerPolicy::COMPANY);
        self::assertSame(ControllerPolicy::COMPANY, ControllerPolicy::policyFor('MadeUpThirdPartyController'));
        self::assertTrue(ControllerPolicy::isAllowedForRestricted('MadeUpThirdPartyController'));
    }

    public function testAdministrativeUiDetection(): void
    {
        self::assertTrue(ControllerPolicy::isAdministrativeUi('EditUser'));
        self::assertTrue(ControllerPolicy::isAdministrativeUi('ListUser'));
        self::assertFalse(ControllerPolicy::isAdministrativeUi('EditFacturaCliente'));
    }

    public function testNormalization(): void
    {
        self::assertSame('EditFacturaCliente', ControllerPolicy::normalize('/EditFacturaCliente?code=1'));
        self::assertSame('Root', ControllerPolicy::normalize('/'));
    }

    public function testOwnershipRegistry(): void
    {
        self::assertSame(OwnershipRegistry::DIRECT, OwnershipRegistry::forModel('FacturaCliente'));
        self::assertSame(OwnershipRegistry::INDIRECT, OwnershipRegistry::forModel('LineaFacturaCliente'));
        self::assertSame(OwnershipRegistry::INDIRECT, OwnershipRegistry::forModel('Partida'));
        self::assertSame(OwnershipRegistry::SHARED, OwnershipRegistry::forModel('Cliente'));
        self::assertSame(OwnershipRegistry::ADMIN, OwnershipRegistry::forModel('User'));
        self::assertSame(OwnershipRegistry::UNSUPPORTED, OwnershipRegistry::forModel('MadeUpModel'));

        self::assertSame(OwnershipRegistry::DIRECT, OwnershipRegistry::forTable('facturascli'));
        self::assertSame(OwnershipRegistry::SHARED, OwnershipRegistry::forTable('clientes'));
        self::assertSame(OwnershipRegistry::ADMIN, OwnershipRegistry::forTable('users'));
        self::assertSame(OwnershipRegistry::INDIRECT, OwnershipRegistry::forTable('partidas'));
        self::assertSame(OwnershipRegistry::INDIRECT, OwnershipRegistry::forTable('stocks'));
        self::assertSame(OwnershipRegistry::UNSUPPORTED, OwnershipRegistry::forTable('lineasfacturascli'));

        self::assertSame(['Asiento', 'idasiento'], OwnershipRegistry::parentOf('Partida'));
        self::assertNull(OwnershipRegistry::parentOf('Cliente'));
        self::assertContains('FacturaCliente', OwnershipRegistry::guardedModels());
        self::assertNotContains('Cliente', OwnershipRegistry::guardedModels());
    }

    public function testCompanyWhere(): void
    {
        $direct = OwnershipRegistry::companyWhere('FacturaCliente', 1);
        self::assertSame('idempresa', $direct[0]->fields);

        $line = OwnershipRegistry::companyWhere('LineaFacturaCliente', 1);
        self::assertSame('idfactura', $line[0]->fields);

        $account = OwnershipRegistry::companyWhere('Cuenta', 1);
        self::assertSame('codejercicio', $account[0]->fields);

        self::assertSame([], OwnershipRegistry::companyWhere('Cliente', 1));
    }

    public function testActionPolicy(): void
    {
        // native controllers keep their native actions (issue #1)
        $cases = [
            ['EditFacturaCliente', 'delete-doc'], ['EditFacturaCliente', 'new-refund'],
            ['EditFacturaCliente', 'create-customer'], ['ListFacturaCliente', 'delete'],
            ['ListFacturaCliente', 'autocomplete'], ['ListFacturaCliente', 'save-filter'],
            ['ListAlbaranCliente', 'clear-filters'], ['ListAlmacen', 'export'], ['EditAlmacen', 'delete'],
            ['EditAlmacen', 'datalist'], ['EditSubcuenta', 'select'], ['EditEjercicio', 'import-accounting'],
            ['EditEjercicio', 'export-accounting'], ['EditFormatoDocumento', 'insert'],
            ['EditSecuenciaDocumento', 'insert'], ['EditFacturaCliente', 'save-paid'],
            ['EditUser', 'assign-all-companies'], ['EditEmpresa', 'reset-multicompany-branding'],
            ['TrialBalance', 'export'],
        ];
        foreach ($cases as [$controller, $action]) {
            self::assertTrue(ActionPolicy::isAllowed($controller, $action, 'POST', true), $controller . ' ' . $action);
            self::assertTrue(ActionPolicy::isAllowed($controller, $action, 'POST', false), $controller . ' ' . $action);
        }
        self::assertTrue(ActionPolicy::isAllowed('EditFacturaCliente', ''));
        self::assertTrue(ActionPolicy::isAllowed('EditFacturaCliente', 'export', 'GET'));
        self::assertFalse(ActionPolicy::isAllowed('EditFacturaCliente', 'save-doc', 'PUT'));

        // the global file library and the native actions that work on every company
        // at once stay reserved to administrators
        $global = [
            ['EditFacturaCliente', 'add-file'], ['ListFacturaCliente', 'look-for-gaps'],
            ['ListFacturaCliente', 'generate-accounting-entries'], ['EditCliente', 'generate-accounting-entries'],
            ['EditCliente', 'update-docs-address'],
        ];
        foreach ($global as [$controller, $action]) {
            $label = $controller . ' ' . $action;
            self::assertFalse(ActionPolicy::isAllowed($controller, $action, 'POST', false), $label);
            self::assertTrue(ActionPolicy::isAllowed($controller, $action, 'POST', true), $label);
        }

        // a third-party controller gets the generic actions, others must be declared
        self::assertTrue(ActionPolicy::isAllowed('EditMadeUpThing', 'insert'));
        self::assertFalse(ActionPolicy::isAllowed('EditMadeUpThing', 'made-up-action'));
        // administrators keep the custom actions of third-party plugins (issue #1)
        self::assertTrue(ActionPolicy::isAllowed('EditMadeUpThing', 'made-up-action', 'POST', true));
        self::assertFalse(ActionPolicy::isAllowed('EditMadeUpThing', 'made-up-action', 'PUT', true));
    }

    public function testCompanyInputsMustBelongToTheCompany(): void
    {
        $first = $this->createCompany('MPA');
        $second = $this->createCompany('MPB');
        $exercise = new \FacturaScripts\Dinamic\Model\Ejercicio();
        $exercise->codejercicio = $this->freeCode(\FacturaScripts\Dinamic\Model\Ejercicio::class, 'P', 3);
        $exercise->nombre = 'Input test';
        $exercise->idempresa = $second->idempresa;
        $exercise->fechainicio = '2030-01-01';
        $exercise->fechafin = '2030-12-31';
        self::assertTrue($exercise->save());
        $this->cleanup[] = $exercise;

        $own = (int)$first->idempresa;
        $code = $exercise->codejercicio;
        self::assertTrue(ActionPolicy::inputsBelongTo(['codejercicio' => '', 'idempresa' => (string)$own], $own));
        // renumbering a foreign fiscal year runs raw SQL in the core: it is refused here
        self::assertFalse(ActionPolicy::inputsBelongTo(['action' => 'renumber', 'exercise' => $code], $own));
        self::assertFalse(ActionPolicy::inputsBelongTo(['codejercicio' => $code], $own));
        self::assertFalse(ActionPolicy::inputsBelongTo(['idempresa' => (string)$second->idempresa], $own));
        self::assertFalse(ActionPolicy::inputsBelongTo(['codejercicio' => ['x']], $own));
        self::assertFalse(ActionPolicy::inputsBelongTo(['idempresa' => ['x']], $own));
        self::assertFalse(ActionPolicy::inputsBelongTo(['idformat' => '999999999'], $own));
        // only a fiscal year being created may name a code that does not exist yet
        self::assertTrue(ActionPolicy::inputsBelongTo(['action' => 'insert', 'codejercicio' => 'ZZ99'], $own));
        self::assertFalse(ActionPolicy::inputsBelongTo(['action' => 'edit', 'codejercicio' => 'ZZ99'], $own));
        self::assertFalse(ActionPolicy::inputsBelongTo(['action' => 'insert', 'exercise' => 'ZZ99'], $own));
        self::assertFalse(ActionPolicy::inputsBelongTo(['action' => 'insert', 'codejercicio' => $code], $own));
        self::assertTrue(ActionPolicy::inputsBelongTo(['exercise' => $code], (int)$second->idempresa));
    }

    public function testPluginState(): void
    {
        PluginState::reset();
        self::assertSame(PluginState::READY, PluginState::status());
        self::assertTrue(PluginState::isInstalled());

        PluginState::markError('test');
        self::assertSame(PluginState::ERROR, PluginState::status());
        self::assertFalse(PluginState::isInstalled());

        PluginState::reset();
        self::assertSame(PluginState::READY, PluginState::status());
    }
}
