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
        self::assertTrue(ActionPolicy::isAllowed('EditFacturaCliente', ''));
        self::assertTrue(ActionPolicy::isAllowed('EditFacturaCliente', 'set-customer'));
        self::assertTrue(ActionPolicy::isAllowed('EditFacturaProveedor', 'save-doc'));
        self::assertTrue(ActionPolicy::isAllowed('EditFacturaCliente', 'save-paid'));
        self::assertTrue(ActionPolicy::isAllowed('EditSubcuenta', 'ledger'));
        self::assertFalse(ActionPolicy::isAllowed('EditAlmacen', 'ledger'));
        self::assertFalse(ActionPolicy::isAllowed('EditFacturaCliente', 'set-supplier'));
        self::assertFalse(ActionPolicy::isAllowed('EditFacturaCliente', 'save-paid', 'GET'));
        self::assertFalse(ActionPolicy::isAllowed('EditFacturaCliente', 'save-doc', 'PUT'));
        self::assertTrue(ActionPolicy::isAllowed('EditFacturaCliente', 'edit'));
        self::assertTrue(ActionPolicy::isAllowed('ListFacturaCliente', 'export'));
        self::assertTrue(ActionPolicy::isAllowed('EditFacturaCliente', 'export', 'GET'));
        self::assertFalse(ActionPolicy::isAllowed('ListFacturaCliente', 'export', 'GET'));
        self::assertFalse(ActionPolicy::isAllowed('EditFacturaCliente', 'made-up-action'));
        self::assertTrue(ActionPolicy::isAllowed('EditUser', 'assign-all-companies'));
        self::assertTrue(ActionPolicy::isAllowed('EditEmpresa', 'reset-multicompany-branding'));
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
