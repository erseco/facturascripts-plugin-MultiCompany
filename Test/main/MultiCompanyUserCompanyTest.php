<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Dinamic\Model\MultiCompanyUserCompany;
use PHPUnit\Framework\TestCase;

final class MultiCompanyUserCompanyTest extends TestCase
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

    public function testValidAssignmentIsSaved(): void
    {
        $user = $this->createUser();
        $company = $this->createCompany();

        $assignment = $this->assign($user, $company);
        self::assertTrue($assignment->exists());
        self::assertNotEmpty($assignment->created_at);
    }

    public function testDuplicateAssignmentIsRejected(): void
    {
        $user = $this->createUser();
        $company = $this->createCompany();
        $this->assign($user, $company);

        $duplicate = new MultiCompanyUserCompany();
        $duplicate->nick = $user->nick;
        $duplicate->idempresa = $company->idempresa;

        self::assertFalse($duplicate->save());
    }

    public function testUnknownReferencesAreRejected(): void
    {
        $company = $this->createCompany();

        $assignment = new MultiCompanyUserCompany();
        $assignment->nick = 'nobody-' . random_int(1000, 9999);
        $assignment->idempresa = $company->idempresa;
        self::assertFalse($assignment->save());

        $user = $this->createUser();
        $assignment = new MultiCompanyUserCompany();
        $assignment->nick = $user->nick;
        $assignment->idempresa = 999999;
        self::assertFalse($assignment->save());
    }

    public function testNonAdminCannotChangeAssignments(): void
    {
        $user = $this->createUser();
        $company = $this->createCompany();
        $assignment = $this->assign($user, $company);

        $this->loginAs($user);

        $newAssignment = new MultiCompanyUserCompany();
        $newAssignment->nick = $user->nick;
        $newAssignment->idempresa = (int)$company->idempresa + 1000;
        self::assertFalse($newAssignment->save());
        self::assertFalse($assignment->delete());
    }

    public function testAdminCanChangeAssignments(): void
    {
        $admin = $this->createAdminUser();
        $user = $this->createUser();
        $company = $this->createCompany();

        $this->loginAs($admin);
        $assignment = new MultiCompanyUserCompany();
        $assignment->nick = $user->nick;
        $assignment->idempresa = $company->idempresa;
        self::assertTrue($assignment->save());
        $this->cleanup[] = $assignment;
        self::assertTrue($assignment->delete());
    }

    /** Issue #1, finding 10: assignments are managed from the user page. */
    public function testUrlsPointToExistingPages(): void
    {
        $assignment = new MultiCompanyUserCompany();
        self::assertSame('ListUser', $assignment->url());
        self::assertSame('ListMultiCompanyUserCompany', $assignment->url('list'));

        $assignment->nick = 'some user';
        self::assertSame('EditUser?code=some%20user&activetab=ListMultiCompanyUserCompanySub', $assignment->url());
        self::assertSame('EditUser?code=some%20user&activetab=ListMultiCompanyUserCompanySub', $assignment->url('edit'));
        self::assertSame('ListUser', $assignment->url('new'));
    }

    public function testInstallReturnsTableSql(): void
    {
        $model = new MultiCompanyUserCompany();
        self::assertSame('multicompany_user_company', $model::tableName());
        self::assertSame('id', $model::primaryColumn());
        self::assertIsString($model->install());
    }
}
