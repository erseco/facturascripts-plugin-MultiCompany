<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\Tools;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\DemoData;
use PHPUnit\Framework\TestCase;

/**
 * The web cron through the real server: a browser session, with or without a
 * selected company, gets the same unattended run as an anonymous caller. It is
 * never sent to the company selection nor refused, under either spelling.
 */
final class CronHttpTest extends TestCase
{
    use DocumentFixtures;
    use HttpTestClient;
    use MultiCompanyFixtures;

    protected function setUp(): void
    {
        if (getenv('MC_REQUIRE_HTTP')) {
            self::assertTrue(function_exists('curl_init') && $this->serverIsReady());
        }
        if (false === function_exists('curl_init') || false === $this->serverIsReady()) {
            self::markTestSkipped('The FacturaScripts server is not available');
        }

        $this->setUpFixtures();
        CompanyContext::withoutContext(static function () {
            DemoData::install();
        });
        $this->cookieJar = tempnam(sys_get_temp_dir(), 'mc-cookies-');
    }

    protected function tearDown(): void
    {
        CompanyContext::withoutContext(function () {
            $this->tearDownFixtures();
        });
        if (is_string($this->cookieJar) && is_file($this->cookieJar)) {
            unlink($this->cookieJar);
        }
    }

    public function testWebCronRunsUnattendedForEveryCaller(): void
    {
        $this->assertCronRuns('/cron', 'anonymous');

        $user = $this->createFullAccessUser([$this->demoCompanyId('atlantico'), $this->demoCompanyId('norte')]);
        $this->login($user->nick, 'Demo1234!');
        // with two companies and none chosen, any page asks for one: the cron does not
        $page = $this->request('GET', '/ListFacturaCliente');
        self::assertContains($page['status'], [302, 303]);
        self::assertStringContainsString('SelectCompany', $page['location']);
        $this->assertCronRuns('/Cron', 'session without a company');

        $this->selectCompany($this->demoCompanyId('atlantico'));
        $this->assertCronRuns('/cron', 'session with a company');
        // and the browser keeps its company afterwards
        self::assertSame(200, $this->request('GET', '/ListFacturaCliente')['status']);
    }

    private function assertCronRuns(string $path, string $caller): void
    {
        $response = $this->request('GET', $path, [], [], 300);
        self::assertSame(200, $response['status'], $caller . ' ' . $path);
        self::assertSame('', $response['location'], $caller . ' ' . $path);
        $finished = strstr(Tools::trans('finished-cron'), '%', true);
        self::assertStringContainsString(trim((string)$finished), $response['body'], $caller . ' ' . $path);
        foreach (['Fatal error', 'Uncaught ', 'SQLSTATE['] as $error) {
            self::assertStringNotContainsString($error, $response['body'], $caller . ' ' . $path);
        }
    }
}
