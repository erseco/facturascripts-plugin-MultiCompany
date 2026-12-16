<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\MultiCompanyUserCompany;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\DemoData;
use PHPUnit\Framework\TestCase;

/**
 * A record of another assigned company opens after an explicit switch; records
 * of unassigned companies stay refused without disclosing anything.
 */
final class CompanySwitchHttpTest extends TestCase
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

    public function testRecordOfAnotherAssignedCompanyOffersTheSwitch(): void
    {
        [$atlantico, $norte] = [$this->demoCompanyId('atlantico'), $this->demoCompanyId('norte')];
        $invoice = FacturaCliente::find((int)$this->demoRecordId('invoice', 'norte'));
        $this->login($this->demoUserNick('multiuser'), DemoData::PASSWORD);
        $this->selectCompany($atlantico);

        // a link to the invoice asks to switch instead of refusing it
        $url = '/EditFacturaCliente?code=' . $invoice->idfactura;
        $response = $this->request('GET', $url);
        self::assertSame(302, $response['status']);
        $expected = '/SelectCompany?switch-to=' . $norte . '&redirect=' . urlencode($url);
        self::assertStringEndsWith($expected, $response['location']);
        self::assertStringNotContainsString($invoice->codigo, $response['body']);

        $page = $this->request('GET', substr($response['location'], strpos($response['location'], '/SelectCompany')));
        self::assertStringContainsString('mc-switch-card', $page['body']);
        self::assertStringContainsString('Norte Demo', $page['body']);
        self::assertStringContainsString('Atlántico Demo', $page['body']);
        self::assertStringContainsString('ListFacturaCliente', $page['body'], 'back to the list');
        self::assertStringNotContainsString($invoice->codigo, $page['body']);

        // nothing changes until the user confirms: the invoice is still not served
        self::assertSame(302, $this->request('GET', $url)['status']);

        $fields = $this->formFields($page['body'], 'idempresa', (string)$norte);
        self::assertSame($url, $fields['redirect']);
        $switch = $this->request('POST', '/SelectCompany', $fields);
        self::assertSame(302, $switch['status']);
        self::assertStringEndsWith($url, $switch['location']);

        $open = $this->request('GET', $url);
        self::assertSame(200, $open['status']);
        self::assertStringContainsString($invoice->codigo, $open['body']);
    }

    public function testRevokedCompanyIsNoLongerOffered(): void
    {
        [$atlantico, $norte] = [$this->demoCompanyId('atlantico'), $this->demoCompanyId('norte')];
        $invoice = FacturaCliente::find((int)$this->demoRecordId('invoice', 'norte'));
        $user = $this->createFullAccessUser([$atlantico, $norte]);
        $this->login($user->nick, 'Demo1234!');
        $this->selectCompany($atlantico);
        $url = '/EditFacturaCliente?code=' . $invoice->idfactura;
        self::assertStringContainsString('switch-to=' . $norte, $this->request('GET', $url)['location']);

        // the assignment is revoked while the session is open
        $assignment = MultiCompanyUserCompany::findWhere([
            Where::eq('nick', $user->nick), Where::eq('idempresa', $norte),
        ]);
        self::assertTrue($assignment->delete());
        $response = $this->request('GET', $url);
        self::assertSame(403, $response['status']);
        self::assertStringNotContainsString($invoice->codigo, $response['body']);
        $page = $this->request('GET', '/SelectCompany?switch-to=' . $norte . '&redirect=' . urlencode($url));
        self::assertStringNotContainsString('mc-switch-card', $page['body']);
    }

    public function testMutationsAndUnassignedCompaniesAreStillRefused(): void
    {
        $atlantico = $this->demoCompanyId('atlantico');
        $norteInvoice = FacturaCliente::find((int)$this->demoRecordId('invoice', 'norte'));
        $teideInvoice = FacturaCliente::find((int)$this->demoRecordId('invoice', 'teide'));
        $this->login($this->demoUserNick('multiuser'), DemoData::PASSWORD);
        $this->selectCompany($atlantico);

        // a record of an unassigned company: the same refusal as a missing one
        $response = $this->request('GET', '/EditFacturaCliente?code=' . $teideInvoice->idfactura);
        self::assertSame(403, $response['status']);
        self::assertStringNotContainsString('switch-to', $response['location']);
        self::assertStringNotContainsString($teideInvoice->codigo, $response['body']);
        self::assertStringNotContainsString('Teide', $response['body']);

        // asking to switch to it by hand shows no confirmation
        $teide = $this->demoCompanyId('teide');
        $page = $this->request('GET', '/SelectCompany?switch-to=' . $teide . '&redirect=%2FListFacturaCliente');
        self::assertStringNotContainsString('mc-switch-card', $page['body']);
        self::assertStringNotContainsString('Teide', $page['body']);

        // a mutation posted to another assigned company's record is refused, never redirected
        $form = $this->pageToken('/ListFacturaCliente');
        $response = $this->request('POST', '/EditFacturaCliente?code=' . $norteInvoice->idfactura, [
            'action' => 'delete-doc',
            'code' => (string)$norteInvoice->idfactura,
        ] + $form['fields']);
        self::assertSame(403, $response['status']);
        self::assertNotNull(FacturaCliente::find($norteInvoice->idfactura));

        // so is an action sent by link, such as printing or exporting it
        $url = '/EditFacturaCliente?code=' . $norteInvoice->idfactura . '&action=export&option=PDF';
        $response = $this->request('GET', $url);
        self::assertSame(403, $response['status']);
        self::assertStringNotContainsString('switch-to', $response['location']);
    }
}
