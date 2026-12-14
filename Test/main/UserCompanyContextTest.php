<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\DbQuery;
use FacturaScripts\Dinamic\Model\User;
use PHPUnit\Framework\TestCase;

final class UserCompanyContextTest extends TestCase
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

    public function testLoadAppliesContextInMemoryOnly(): void
    {
        $user = $this->createUser();
        $company = $this->createCompany('MUA');
        $this->assign($user, $company);
        $storedCompany = $user->idempresa;

        $this->useCompanyContext((int)$company->idempresa, $user->nick, false);
        $loaded = new User();
        self::assertTrue($loaded->load($user->nick));
        self::assertSame((int)$company->idempresa, (int)$loaded->idempresa);

        // saving must not persist the request-scoped company
        $loaded->email = 'updated' . random_int(1000, 9999) . '@example.com';
        self::assertTrue($loaded->save());

        $row = DbQuery::table('users')
            ->select('idempresa')
            ->whereEq('nick', $user->nick)
            ->first();
        self::assertSame($storedCompany, $row['idempresa']);

        // update() is protected the same way
        self::assertTrue($loaded->update(['email' => 'another' . random_int(1000, 9999) . '@example.com']));
        $row = DbQuery::table('users')
            ->select('idempresa')
            ->whereEq('nick', $user->nick)
            ->first();
        self::assertSame($storedCompany, $row['idempresa']);
    }

    public function testClearRemovesAppliedContext(): void
    {
        $user = $this->createUser();
        $company = $this->createCompany('MUB');
        $this->assign($user, $company);

        $this->useCompanyContext((int)$company->idempresa, $user->nick, false);
        $loaded = new User();
        $loaded->load($user->nick);
        self::assertSame((int)$company->idempresa, (int)$loaded->idempresa);

        $loaded->clear();
        self::assertNull($loaded->idempresa);
    }

    public function testOtherUsersAreNotAffectedByContext(): void
    {
        $user = $this->createUser();
        $other = $this->createUser();
        $company = $this->createCompany('MUC');
        $this->assign($user, $company);

        $this->useCompanyContext((int)$company->idempresa, $user->nick, false);
        $loaded = new User();
        $loaded->load($other->nick);

        self::assertNotSame((int)$company->idempresa, (int)$loaded->idempresa);
    }
}
