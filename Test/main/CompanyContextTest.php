<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\SelectionToken;
use PHPUnit\Framework\TestCase;

final class CompanyContextTest extends TestCase
{
    use MultiCompanyFixtures;

    /** @var array */
    private $cookies;

    protected function setUp(): void
    {
        $this->setUpFixtures();
        $this->cookies = $_COOKIE;
        $_COOKIE = [];
    }

    protected function tearDown(): void
    {
        $_COOKIE = $this->cookies;
        $this->tearDownFixtures();
    }

    public function testSignedCookieResolvesTheCompany(): void
    {
        $user = $this->createUser();
        $company = $this->createCompany();
        $this->assign($user, $company);

        $this->authenticate($user);
        $this->setSelection($user, (int)$company->idempresa);

        self::assertSame((int)$company->idempresa, CompanyContext::companyId());
        self::assertSame($user->nick, CompanyContext::nick());
        self::assertTrue(CompanyContext::isAuthenticated());
        self::assertFalse(CompanyContext::isAdmin());
    }

    public function testAdminDoesNotNeedAssignment(): void
    {
        $admin = $this->createAdminUser();
        $company = $this->createCompany();

        $this->authenticate($admin);
        $this->setSelection($admin, (int)$company->idempresa);

        self::assertSame((int)$company->idempresa, CompanyContext::companyId());
        self::assertTrue(CompanyContext::isAdmin());
    }

    public function testTamperedCookieIsRejected(): void
    {
        $user = $this->createUser();
        $company = $this->createCompany();
        $this->assign($user, $company);

        $this->authenticate($user);
        $token = SelectionToken::create((int)$company->idempresa, $user->nick, $user->logkey);
        $parts = explode('|', $token);
        $parts[1] = (string)((int)$company->idempresa + 1);
        $_COOKIE[CompanyContext::COOKIE_NAME] = implode('|', $parts);

        self::assertNull(CompanyContext::companyId());
    }

    public function testExpiredCookieIsRejected(): void
    {
        $user = $this->createUser();
        $company = $this->createCompany();
        $this->assign($user, $company);

        $this->authenticate($user);
        $_COOKIE[CompanyContext::COOKIE_NAME] = SelectionToken::create(
            (int)$company->idempresa,
            $user->nick,
            $user->logkey,
            time() - SelectionToken::ttl() - 10
        );

        self::assertNull(CompanyContext::companyId());
    }

    public function testNewLoginInvalidatesPreviousSelection(): void
    {
        $user = $this->createUser();
        $company = $this->createCompany();
        $this->assign($user, $company);

        $this->authenticate($user);
        $this->setSelection($user, (int)$company->idempresa);
        self::assertNotNull(CompanyContext::companyId());

        // simulate a new authentication session: the logkey rotates
        CompanyContext::reset();
        $user->newLogkey('127.0.0.1', 'test');
        $user->save();
        $this->authenticate($user);

        self::assertNull(CompanyContext::companyId());
    }

    public function testRevokedAssignmentInvalidatesContext(): void
    {
        $user = $this->createUser();
        $company = $this->createCompany();
        $assignment = $this->assign($user, $company);

        $this->authenticate($user);
        $this->setSelection($user, (int)$company->idempresa);
        self::assertNotNull(CompanyContext::companyId());

        $assignment->delete();
        CompanyContext::reset();
        $this->authenticate($user);

        self::assertNull(CompanyContext::companyId());
    }

    public function testNoCookiesMeansNoContext(): void
    {
        self::assertNull(CompanyContext::companyId());
        self::assertFalse(CompanyContext::isAuthenticated());
        self::assertNull(CompanyContext::nick());
        self::assertSame('/', CompanyContext::cookiePath());
    }

    public function testUnknownUserIsRejected(): void
    {
        $_COOKIE['fsNick'] = 'nobody-' . random_int(1000, 9999);
        $_COOKIE['fsLogkey'] = 'whatever';
        $_COOKIE[CompanyContext::COOKIE_NAME] = 'v1|1|9999999999|invalid';
        CompanyContext::reset();

        self::assertNull(CompanyContext::companyId());
        self::assertFalse(CompanyContext::isAuthenticated());
    }

    public function testDisabledUserIsRejected(): void
    {
        $user = $this->createUser();
        $company = $this->createCompany('MDA');
        $this->assign($user, $company);
        $user->enabled = false;
        $user->save();

        $this->authenticate($user);
        $this->setSelection($user, (int)$company->idempresa);

        self::assertNull(CompanyContext::companyId());
    }

    public function testUnknownCompanyIsRejected(): void
    {
        $user = $this->createUser();

        $this->authenticate($user);
        $this->setSelection($user, 999999);

        self::assertNull(CompanyContext::companyId());
    }

    public function testAuthenticatedWithoutSelection(): void
    {
        $user = $this->createUser();
        $this->authenticate($user);

        self::assertTrue(CompanyContext::isAuthenticated());
        self::assertSame($user->nick, CompanyContext::nick());
        self::assertNull(CompanyContext::companyId());
    }

    public function testSelectSetsRequestContext(): void
    {
        $user = $this->createUser();
        $company = $this->createCompany('MDS');

        CompanyContext::select((int)$company->idempresa, $user->nick, false);

        self::assertSame((int)$company->idempresa, CompanyContext::companyId());
        self::assertSame($user->nick, CompanyContext::nick());
        self::assertFalse(CompanyContext::isAdmin());
    }

    public function testWithoutContextHidesCompanyTemporarily(): void
    {
        $company = $this->createCompany('MDX');
        CompanyContext::select((int)$company->idempresa, 'tester', true);
        self::assertSame((int)$company->idempresa, CompanyContext::companyId());

        $inside = CompanyContext::withoutContext(static function () {
            return CompanyContext::companyId();
        });

        self::assertNull($inside);
        self::assertSame((int)$company->idempresa, CompanyContext::companyId());
    }

    public function testContextAccessors(): void
    {
        self::assertNull(CompanyContext::generation());
        self::assertFalse(CompanyContext::hasSelection());
        self::assertNull(CompanyContext::failure());
        self::assertSame('', CompanyContext::formContext());
        self::assertFalse(CompanyContext::validateFormContext(''));

        $company = $this->createCompany('MDT');
        CompanyContext::select((int)$company->idempresa, 'tester', true, 'generation-x');
        self::assertSame('generation-x', CompanyContext::generation());
        self::assertTrue(CompanyContext::hasSelection());
        self::assertNotEmpty(CompanyContext::formContext());
    }

    /**
     * @runInSeparateProcess
     */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    public function testCookieHelpersAndSecureDetection(): void
    {
        $https = $_SERVER['HTTPS'] ?? null;
        try {
            $_SERVER['HTTPS'] = 'on';
            self::assertTrue(CompanyContext::isSecureRequest());
            unset($_SERVER['HTTPS']);
            self::assertFalse(CompanyContext::isSecureRequest());

            CompanyContext::storeToken('opaque-token', false);
            CompanyContext::clearCookie(false);
            self::assertTrue(true);
        } finally {
            if (null === $https) {
                unset($_SERVER['HTTPS']);
            } else {
                $_SERVER['HTTPS'] = $https;
            }
        }
    }

    private function authenticate($user): void
    {
        $_COOKIE['fsNick'] = $user->nick;
        $_COOKIE['fsLogkey'] = $user->logkey;
        CompanyContext::reset();
    }

    private function setSelection($user, int $companyId): void
    {
        $_COOKIE[CompanyContext::COOKIE_NAME] = SelectionToken::create(
            $companyId,
            $user->nick,
            $user->logkey
        );
        CompanyContext::reset();
    }
}
