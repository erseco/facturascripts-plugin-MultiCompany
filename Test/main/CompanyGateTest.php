<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Plugins\MultiCompany\Lib\CompanyGate;
use PHPUnit\Framework\TestCase;

final class CompanyGateTest extends TestCase
{
    public function testControllerFromPath(): void
    {
        self::assertSame('Root', CompanyGate::controllerFromPath('/'));
        self::assertSame('Dashboard', CompanyGate::controllerFromPath('/Dashboard'));
        self::assertSame('ListFacturaCliente', CompanyGate::controllerFromPath('/ListFacturaCliente?offset=20'));
    }

    public function testRestrictedControllerPolicy(): void
    {
        self::assertTrue(CompanyGate::isControllerAllowedForRestricted('EditFacturaCliente'));
        self::assertTrue(CompanyGate::isControllerAllowedForRestricted('ListFacturaCliente'));
        self::assertTrue(CompanyGate::isControllerAllowedForRestricted('ListCliente'));
        self::assertTrue(CompanyGate::isControllerAllowedForRestricted('EditUser'));
        self::assertTrue(CompanyGate::isControllerAllowedForRestricted('MultiCompanyHome'));
        self::assertTrue(CompanyGate::isControllerAllowedForRestricted('SelectCompany'));
        self::assertFalse(CompanyGate::isControllerAllowedForRestricted('Dashboard'));
        self::assertFalse(CompanyGate::isControllerAllowedForRestricted('EditAttachedFile'));
        self::assertFalse(CompanyGate::isControllerAllowedForRestricted('ListAttachedFile'));
        self::assertFalse(CompanyGate::isControllerAllowedForRestricted('MegaSearch'));
        self::assertFalse(CompanyGate::isControllerAllowedForRestricted('AdminPlugins'));
        self::assertFalse(CompanyGate::isControllerAllowedForRestricted('PluginMadeUpController'));
    }

    public function testUrlUsesRoute(): void
    {
        self::assertStringContainsString('/SelectCompany', CompanyGate::url('SelectCompany'));
        self::assertStringContainsString('/MultiCompanyHome', CompanyGate::url('/MultiCompanyHome'));
    }
}
