<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Dinamic\Model\Cliente;
use FacturaScripts\Dinamic\Model\EmailSent;
use FacturaScripts\Dinamic\Model\User;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\DemoData;
use PHPUnit\Framework\TestCase;

/**
 * Administrative records (sent emails, other users) stay with administrators,
 * also as secondary tabs of pages a restricted user may open. The user's own
 * profile is the only administrative form a restricted user can edit.
 */
final class AdministrativeDataHttpTest extends TestCase
{
    use DocumentFixtures;
    use HttpTestClient;
    use MultiCompanyFixtures;

    private const SUBJECT = 'MC-ADMIN-DATA-SUBJECT';

    /** @var Cliente|null */
    private $customer;

    /** @var EmailSent|null */
    private $email;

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
            foreach ([$this->email, $this->customer] as $record) {
                if (null !== $record && $record->exists()) {
                    $record->delete();
                }
            }
            $this->tearDownFixtures();
        });
        if (is_string($this->cookieJar) && is_file($this->cookieJar)) {
            unlink($this->cookieJar);
        }
    }

    public function testSentEmailsOfSharedCustomersStayWithAdministrators(): void
    {
        $url = '/EditCliente?code=' . $this->customerWithEmail();
        $this->login($this->demoUserNick('multiuser'), DemoData::PASSWORD);
        $this->selectCompany($this->demoCompanyId('atlantico'));

        // the customer opens, without its sent emails: not as a tab, not on request, not exported
        $page = $this->request('GET', $url);
        self::assertSame(200, $page['status']);
        self::assertStringContainsString($this->customer->nombre, $page['body']);
        self::assertStringNotContainsString(self::SUBJECT, $page['body']);
        $tab = $this->request('GET', $url . '&activetab=ListEmailSent');
        self::assertStringNotContainsString(self::SUBJECT, $tab['body']);
        $export = $this->request('GET', $url . '&activetab=ListEmailSent&action=export&option=CSV');
        self::assertStringNotContainsString(self::SUBJECT, $export['body']);

        // administrators keep them
        $this->request('GET', '/login?action=logout');
        $this->login('admin', 'admin');
        $this->selectCompany($this->demoCompanyId('atlantico'));
        self::assertStringContainsString(self::SUBJECT, $this->request('GET', $url)['body']);
    }

    public function testRestrictedUserEditsOnlyTheirOwnProfile(): void
    {
        // native permissions on every page, users included: MultiCompany decides
        $atlantico = $this->demoCompanyId('atlantico');
        $nick = $this->createFullAccessUser([$atlantico])->nick;
        $other = $this->demoUserNick('norte');
        $otherEmail = User::find($other)->email;
        $this->login($nick, 'Demo1234!');
        $this->selectCompany($atlantico);

        // their own profile opens and saves
        $page = $this->request('GET', '/EditUser?code=' . urlencode($nick));
        self::assertSame(200, $page['status']);
        $fields = $this->formFields($page['body'], 'email');
        self::assertSame($nick, $fields['code'] ?? $fields['nick'] ?? null);
        $fields['email'] = 'own-profile@example.test';
        $this->request('POST', '/EditUser?code=' . urlencode($nick), $fields);
        self::assertSame('own-profile@example.test', User::find($nick)->email);

        // the same form aimed at another user changes nothing and shows nothing
        $fields['code'] = $other;
        $fields['nick'] = $other;
        $fields['email'] = 'stolen@example.test';
        $response = $this->request('POST', '/EditUser?code=' . urlencode($other), $fields);
        self::assertNotSame(200, $response['status']);
        self::assertSame($otherEmail, User::find($other)->email);
        $response = $this->request('GET', '/EditUser?code=' . urlencode($other));
        self::assertNotSame(200, $response['status']);
        self::assertStringNotContainsString((string)$otherEmail, $response['body']);

        // nor can a new user be created, nor the user list be opened
        $fields['code'] = '';
        $fields['nick'] = 'mc_created_by_user';
        $fields['action'] = 'insert';
        $this->request('POST', '/EditUser', $fields);
        self::assertNull(User::find('mc_created_by_user'));
        self::assertNotSame(200, $this->request('GET', '/ListUser')['status']);
    }

    /** A shared customer with an email sent about a document. */
    private function customerWithEmail(): string
    {
        CompanyContext::withoutContext(function () {
            $this->customer = new Cliente();
            $this->customer->nombre = 'MultiCompany email customer';
            $this->customer->cifnif = 'B' . random_int(10000000, 99999999);
            $this->customer->email = 'mc-admin-data@example.test';
            self::assertTrue($this->customer->save());

            $this->email = new EmailSent();
            $this->email->addressee = $this->customer->email;
            $this->email->body = 'Invoice of another company';
            $this->email->email_from = 'office@example.test';
            $this->email->nick = 'admin';
            $this->email->subject = self::SUBJECT;
            self::assertTrue($this->email->save());
        });

        return (string)$this->customer->codcliente;
    }
}
