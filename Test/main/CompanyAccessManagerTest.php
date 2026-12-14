<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Plugins\MultiCompany\Lib\CompanyAccessManager;
use PHPUnit\Framework\TestCase;

final class CompanyAccessManagerTest extends TestCase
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

    public function testAdminHasGlobalAccess(): void
    {
        $admin = $this->createAdminUser();
        $company = $this->createCompany();

        self::assertTrue(CompanyAccessManager::canAccess($admin, (int)$company->idempresa));
        self::assertCount(1, array_filter(
            CompanyAccessManager::authorizedCompanies($admin),
            static function ($item) use ($company) {
                return (int)$item->idempresa === (int)$company->idempresa;
            }
        ));
    }

    public function testNonAdminNeedsExplicitAssignment(): void
    {
        $user = $this->createUser();
        $company = $this->createCompany();

        self::assertFalse(CompanyAccessManager::canAccess($user, (int)$company->idempresa));
        self::assertSame([], CompanyAccessManager::authorizedCompanies($user));

        $this->assign($user, $company);
        self::assertTrue(CompanyAccessManager::canAccess($user, (int)$company->idempresa));
        self::assertCount(1, CompanyAccessManager::authorizedCompanies($user));
    }

    public function testRevokedAssignmentIsDeniedImmediately(): void
    {
        $user = $this->createUser();
        $company = $this->createCompany();
        $assignment = $this->assign($user, $company);

        self::assertTrue(CompanyAccessManager::canAccess($user, (int)$company->idempresa));
        $assignment->delete();
        self::assertFalse(CompanyAccessManager::canAccess($user, (int)$company->idempresa));
    }

    public function testDisabledUserIsDenied(): void
    {
        $user = $this->createUser();
        $company = $this->createCompany();
        $this->assign($user, $company);

        $user->enabled = false;
        $user->save();
        self::assertFalse(CompanyAccessManager::canAccess($user, (int)$company->idempresa));
    }

    public function testUnknownCompanyIsDenied(): void
    {
        $admin = $this->createAdminUser();
        self::assertFalse(CompanyAccessManager::canAccess($admin, 999999));
    }
}
