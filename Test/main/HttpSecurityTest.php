<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\ApiKey;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\MultiCompanyDemoRecord;
use FacturaScripts\Dinamic\Model\User;
use FacturaScripts\Plugins\MultiCompany\Lib\DemoData;
use FacturaScripts\Plugins\MultiCompany\Lib\SecurityMigration;
use PHPUnit\Framework\TestCase;

/**
 * End-to-end HTTP checks against the running FacturaScripts server.
 *
 * They run inside the Docker environment (the PHP matrix job has no web
 * server and skips them). The demo dataset is provisioned safely first.
 */
final class HttpSecurityTest extends TestCase
{
    use HttpTestClient;

    private const PASSWORD = 'admin';

    /** @var Almacen[] */
    private $cleanupWarehouses = [];

    protected function setUp(): void
    {
        if (getenv('MC_REQUIRE_HTTP')) {
            self::assertTrue(function_exists('curl_init') && $this->serverIsReady());
        }
        if (false === function_exists('curl_init')) {
            self::markTestSkipped('The curl extension is not available');
        }
        if (false === $this->serverIsReady()) {
            self::markTestSkipped('The FacturaScripts server is not available');
        }

        DemoData::install();
        $this->cookieJar = tempnam(sys_get_temp_dir(), 'mc-cookies-');
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->cleanupWarehouses) as $warehouse) {
            try {
                $warehouse->delete();
            } catch (\Throwable $exception) {
                // best effort cleanup
            }
        }
        $this->cleanupWarehouses = [];

        if (is_string($this->cookieJar) && is_file($this->cookieJar)) {
            unlink($this->cookieJar);
        }
    }

    public function testSigningKeyIsNotPublic(): void
    {
        foreach (['/MyFiles/multicompany.secret', '/selection.key'] as $path) {
            $response = $this->request('GET', $path);
            self::assertNotSame(200, $response['status']);
            self::assertDoesNotMatchRegularExpression('/^[0-9a-f]{64}$/D', trim($response['body']));
        }
    }

    public function testLoginRequiresCompanySelectionAndPersistsDuringNavigation(): void
    {
        $this->login('admin', self::PASSWORD);

        $response = $this->request('GET', '/Dashboard');
        self::assertSame(302, $response['status']);
        self::assertStringContainsString('/SelectCompany', $response['location']);

        $response = $this->request('GET', '/SelectCompany?redirect=%2FDashboard');
        self::assertSame(200, $response['status']);
        self::assertStringContainsString('mc-company-card', $response['body']);

        $this->selectCompanyFromPage($response['body'], $this->demoCompanyId('atlantico'));

        $response = $this->request('GET', '/Dashboard');
        self::assertSame(200, $response['status']);
        self::assertStringContainsString('Atlántico', $response['body']);

        // ordinary navigation does not ask again
        $response = $this->request('GET', '/ListAlmacen');
        self::assertSame(200, $response['status']);
    }

    public function testTamperedSelectionCookieIsRejected(): void
    {
        $this->login('admin', self::PASSWORD);
        $response = $this->request('GET', '/SelectCompany');
        $this->selectCompanyFromPage($response['body'], $this->demoCompanyId('atlantico'));

        $cookies = $this->cookies();
        $token = $cookies['fsMultiCompany'] ?? '';
        self::assertNotSame('', $token);
        $parts = explode('|', $token);
        $parts[1] = (string)((int)$parts[1] + 1);
        $this->setCookie('fsMultiCompany', implode('|', $parts));

        $response = $this->request('GET', '/Dashboard');
        self::assertSame(302, $response['status']);
        self::assertStringContainsString('/SelectCompany', $response['location']);
    }

    public function testLogoutRequiresANewSelection(): void
    {
        $this->login('admin', self::PASSWORD);
        $response = $this->request('GET', '/SelectCompany');
        $this->selectCompanyFromPage($response['body'], $this->demoCompanyId('atlantico'));

        $response = $this->request('GET', '/Dashboard');
        self::assertSame(
            1,
            preg_match('/action=logout(?:&amp;|&)multireqtoken=([^"&]+)/', $response['body'], $matches)
        );
        $logout = html_entity_decode($matches[1], ENT_QUOTES);
        $response = $this->request('GET', '/login?action=logout&multireqtoken=' . urlencode($logout));
        // Since core d0ff38772, logout redirects to the login form.
        if (302 === $response['status']) {
            self::assertSame('/login', $response['location']);
            $response = $this->request('GET', '/login');
        }
        self::assertSame(200, $response['status']);
        self::assertStringContainsString('name="fsNick"', $response['body']);

        $this->login('admin', self::PASSWORD);
        $response = $this->request('GET', '/Dashboard');
        self::assertSame(302, $response['status']);
        self::assertStringContainsString('/SelectCompany', $response['location']);
    }

    public function testRestrictedUserOnlySeesAssignedCompany(): void
    {
        $nick = $this->demoUserNick('norte');
        $this->login($nick, DemoData::PASSWORD);

        $response = $this->request('GET', '/SelectCompany');
        self::assertSame(200, $response['status']);
        self::assertStringContainsString('Norte Demo', $response['body']);
        self::assertStringNotContainsString('mc-company-card-name">Atlántico', $response['body']);
        self::assertStringNotContainsString('mc-company-card-name">Teide', $response['body']);

        $this->selectCompanyFromPage($response['body'], $this->demoCompanyId('norte'));

        $response = $this->request('GET', '/Dashboard');
        self::assertSame(302, $response['status']);
        self::assertStringContainsString('denied=Dashboard', $response['location']);

        $response = $this->request('GET', '/EditEmpresa');
        self::assertSame(302, $response['status']);
        self::assertStringContainsString('denied=EditEmpresa', $response['location']);

        $response = $this->request('GET', '/ListAlmacen');
        self::assertSame(200, $response['status']);

        $response = $this->request('GET', '/EditUser?code=admin');
        self::assertSame(302, $response['status']);
        self::assertStringContainsString('denied=EditUser', $response['location']);
    }

    public function testUserWithoutCompaniesCannotEnter(): void
    {
        $this->login($this->demoUserNick('restricted'), DemoData::PASSWORD);

        $response = $this->request('GET', '/SelectCompany');
        self::assertSame(200, $response['status']);
        self::assertStringContainsString(
            \FacturaScripts\Core\Tools::trans('multicompany-no-companies'),
            $response['body']
        );
        self::assertSame(0, preg_match('/mc-company-card-name/', $response['body']));
    }

    public function testCrossCompanyRecordReadIsDenied(): void
    {
        $foreignWarehouse = $this->createForeignWarehouse();
        $this->login($this->demoUserNick('norte'), DemoData::PASSWORD);
        $response = $this->request('GET', '/SelectCompany');
        $this->selectCompanyFromPage($response['body'], $this->demoCompanyId('norte'));

        $response = $this->request('GET', '/EditAlmacen?code=' . urlencode($foreignWarehouse->codalmacen));
        self::assertSame(403, $response['status']);
        self::assertStringNotContainsString($foreignWarehouse->nombre, $response['body']);
    }

    public function testUntrustedDocumentActionsAreStoppedBeforeDispatch(): void
    {
        $this->login($this->demoUserNick('atlantico'), DemoData::PASSWORD);
        $response = $this->request('GET', '/SelectCompany');
        $this->selectCompanyFromPage($response['body'], $this->demoCompanyId('atlantico'));
        $id = MultiCompanyDemoRecord::findRecord('invoice', 'atlantico')->idrecord;
        $url = '/EditFacturaCliente?code=' . $id;
        $before = \FacturaScripts\Dinamic\Model\FacturaCliente::find($id);
        // the native permissions and form token refuse them: nothing changes
        $this->request('GET', $url . '&action=save-paid');
        $this->request('POST', $url, ['action' => 'save-paid']);
        $this->request('POST', $url, ['action' => 'save-doc', 'multireqtoken' => 'invalid']);
        $after = \FacturaScripts\Dinamic\Model\FacturaCliente::find($id);
        self::assertSame($before->pagada, $after->pagada);
        self::assertSame($before->idasiento, $after->idasiento);
        self::assertSame($before->total, $after->total);
    }

    public function testCrossCompanyInvoiceReadAndDeleteAreDenied(): void
    {
        $this->login($this->demoUserNick('atlantico'), DemoData::PASSWORD);
        $response = $this->request('GET', '/SelectCompany');
        $this->selectCompanyFromPage($response['body'], $this->demoCompanyId('atlantico'));

        $norteInvoice = new FacturaCliente();
        self::assertTrue($norteInvoice->load((int)$this->demoRecordId('invoice', 'norte')));

        $response = $this->request('GET', '/EditFacturaCliente?code=' . $norteInvoice->idfactura);
        self::assertSame(403, $response['status']);
        self::assertStringNotContainsString($norteInvoice->codigo, $response['body']);
        self::assertStringNotContainsString($norteInvoice->nombrecliente, $response['body']);

        $atlanticoInvoice = new FacturaCliente();
        self::assertTrue($atlanticoInvoice->load((int)$this->demoRecordId('invoice', 'atlantico')));
        $page = $this->request('GET', '/EditFacturaCliente?code=' . $atlanticoInvoice->idfactura);
        self::assertSame(200, $page['status']);
        preg_match('/name="multireqtoken" value="([^"]+)"/', $page['body'], $tokenMatch);
        self::assertNotEmpty($tokenMatch[1] ?? '');

        $response = $this->request('POST', '/EditFacturaCliente?code=' . $norteInvoice->idfactura, [
            'action' => 'delete',
            'code' => (string)$norteInvoice->idfactura,
            'multireqtoken' => html_entity_decode($tokenMatch[1], ENT_QUOTES),
        ]);
        self::assertSame(403, $response['status']);

        $unchanged = new FacturaCliente();
        self::assertTrue($unchanged->load((int)$norteInvoice->idfactura), 'the foreign invoice must not be deleted');
    }

    public function testApiKeyOfRestrictedUserIsRejected(): void
    {
        $user = new User();
        self::assertTrue($user->load($this->demoUserNick('norte')));

        $apiKey = new ApiKey();
        $apiKey->apikey = 'mctest' . random_int(100000, 999999);
        $apiKey->nick = $user->nick;
        $apiKey->description = 'MultiCompany HTTP test';
        $apiKey->enabled = true;
        self::assertTrue($apiKey->save());

        try {
            $response = $this->request('GET', '/api/3/plugins', [], ['X-Auth-Token: ' . $apiKey->apikey]);
            self::assertSame(403, $response['status']);
            self::assertStringContainsString('MultiCompany', $response['body']);
        } finally {
            $apiKey->delete();
        }
    }

    public function testLegacySecretIsNoLongerServed(): void
    {
        $path = FS_FOLDER . '/MyFiles/' . SecurityMigration::LEGACY_FILE;
        file_put_contents($path, str_repeat('cd', 32));

        try {
            $response = $this->request('GET', '/MyFiles/' . SecurityMigration::LEGACY_FILE);
            self::assertSame(200, $response['status'], 'the 0.1 exposure must still be reproducible');

            self::assertTrue(SecurityMigration::run());
            self::assertFileDoesNotExist($path);

            $response = $this->request('GET', '/MyFiles/' . SecurityMigration::LEGACY_FILE);
            self::assertSame(404, $response['status'], 'the legacy secret must not be served after migration');
        } finally {
            @unlink($path);
        }
    }

    /** A form opened in one company and submitted after switching company is rejected. */
    public function testStaleFormIsRejectedAfterSwitchingCompany(): void
    {
        $warehouse = $this->createForeignWarehouse();
        $this->login('admin', self::PASSWORD);
        $this->selectCompany($this->demoCompanyId('atlantico'));
        $form = $this->pageToken('/EditAlmacen?code=' . urlencode($warehouse->codalmacen));
        self::assertSame(200, $form['page']['status']);

        $this->selectCompany($this->demoCompanyId('norte'));
        $response = $this->request('POST', '/EditAlmacen?code=' . urlencode($warehouse->codalmacen), [
            'action' => 'edit',
            'activetab' => 'EditAlmacen',
            'code' => $warehouse->codalmacen,
            'codalmacen' => $warehouse->codalmacen,
            'idempresa' => (string)$warehouse->idempresa,
            'nombre' => 'Renamed from a stale tab',
        ] + $form['fields']);
        self::assertSame(403, $response['status']);

        $stored = new Almacen();
        self::assertTrue($stored->load($warehouse->codalmacen));
        self::assertSame($warehouse->nombre, $stored->nombre);
    }
}
