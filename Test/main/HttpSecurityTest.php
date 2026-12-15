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
    private const PASSWORD = 'admin';

    /** @var string */
    private $cookieJar;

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
        self::assertSame(200, $response['status']);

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
        self::assertSame(403, $this->request('GET', $url . '&action=save-paid')['status']);
        self::assertSame(403, $this->request('POST', $url, ['action' => 'save-paid'])['status']);
        self::assertSame(403, $this->request('POST', $url, [
            'action' => 'save-doc', 'multicompany_context' => 'invalid',
        ])['status']);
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
        preg_match('/name="multicompany_context" value="([^"]+)"/', $page['body'], $contextMatch);
        self::assertNotEmpty($tokenMatch[1] ?? '');
        self::assertNotEmpty($contextMatch[1] ?? '');

        $response = $this->request('POST', '/EditFacturaCliente?code=' . $norteInvoice->idfactura, [
            'action' => 'delete',
            'code' => (string)$norteInvoice->idfactura,
            'multicompany_context' => html_entity_decode($contextMatch[1], ENT_QUOTES),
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

            SecurityMigration::run();

            $response = $this->request('GET', '/MyFiles/' . SecurityMigration::LEGACY_FILE);
            self::assertSame(404, $response['status'], 'the legacy secret must not be served after migration');
        } finally {
            @unlink($path);
        }
    }

    public function testFormsContainServerIssuedContext(): void
    {
        $this->login('admin', self::PASSWORD);
        $response = $this->request('GET', '/SelectCompany');
        $this->selectCompanyFromPage($response['body'], $this->demoCompanyId('atlantico'));

        $response = $this->request('GET', '/EditFacturaCliente');
        self::assertSame(200, $response['status']);
        self::assertGreaterThan(
            0,
            preg_match_all('/name="multicompany_context" value="([^"]+)"/', $response['body'], $matches)
        );
        self::assertStringStartsWith('f1|', html_entity_decode($matches[1][0], ENT_QUOTES));
    }

    private function baseUrl(): string
    {
        return rtrim((string)(getenv('FS_TEST_BASE_URL') ?: 'http://localhost:8080'), '/');
    }

    private function cookies(): array
    {
        $cookies = [];
        foreach (file($this->cookieJar) ?: [] as $line) {
            $line = str_starts_with($line, '#HttpOnly_') ? substr($line, strlen('#HttpOnly_')) : $line;
            if (empty($line) || $line[0] === '#' || strpos($line, "\t") === false) {
                continue;
            }

            $parts = explode("\t", rtrim($line, "\n"));
            if (count($parts) >= 7) {
                $cookies[$parts[5]] = urldecode($parts[6]);
            }
        }

        return $cookies;
    }

    private function createForeignWarehouse(): Almacen
    {
        $company = new Empresa();
        self::assertTrue($company->load($this->demoCompanyId('atlantico')));

        $warehouse = new Almacen();
        $warehouse->codalmacen = 'H' . random_int(100, 999);
        $warehouse->nombre = 'Foreign warehouse ' . random_int(1000, 9999);
        $warehouse->idempresa = $company->idempresa;
        self::assertTrue($warehouse->save());
        $this->cleanupWarehouses[] = $warehouse;

        return $warehouse;
    }

    private function demoCompanyId(string $key): int
    {
        $record = MultiCompanyDemoRecord::findRecord('company', $key);
        self::assertNotNull($record);

        return (int)$record->idrecord;
    }

    private function demoRecordId(string $entity, string $key): string
    {
        $record = MultiCompanyDemoRecord::findRecord($entity, $key);
        self::assertNotNull($record);

        return $record->idrecord;
    }

    private function demoUserNick(string $key): string
    {
        $record = MultiCompanyDemoRecord::findRecord('user', $key);
        self::assertNotNull($record);

        return $record->idrecord;
    }

    private function login(string $nick, string $password): void
    {
        $response = $this->request('GET', '/login');
        self::assertSame(200, $response['status']);
        self::assertSame(1, preg_match('/name="multireqtoken" value="([^"]+)"/', $response['body'], $matches));

        $response = $this->request('POST', '/login', [
            'action' => 'login',
            'fsNick' => $nick,
            'fsPassword' => $password,
            'multireqtoken' => html_entity_decode($matches[1], ENT_QUOTES),
        ]);
        self::assertContains($response['status'], [302, 303]);
    }

    private function request(string $method, string $path, array $data = [], array $headers = []): array
    {
        $handle = curl_init($this->baseUrl() . $path);
        curl_setopt_array($handle, [
            CURLOPT_COOKIEJAR => $this->cookieJar,
            CURLOPT_COOKIEFILE => $this->cookieJar,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADER => true,
            CURLOPT_HTTPHEADER => array_merge(['Expect:'], $headers),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
        ]);

        if ('POST' === $method) {
            curl_setopt($handle, CURLOPT_POST, true);
            curl_setopt($handle, CURLOPT_POSTFIELDS, http_build_query($data));
        }

        $raw = (string)curl_exec($handle);
        $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $headerSize = (int)curl_getinfo($handle, CURLINFO_HEADER_SIZE);

        $headersRaw = substr($raw, 0, $headerSize);
        $body = substr($raw, $headerSize);
        $location = '';
        if (preg_match('/^Location:\s*(.+)$/mi', $headersRaw, $matches)) {
            $location = trim($matches[1]);
        }

        return ['body' => $body, 'location' => $location, 'status' => $status];
    }

    private function selectCompanyFromPage(string $html, int $companyId): void
    {
        self::assertGreaterThan(0, preg_match_all('/<form\b.*?<\/form>/s', $html, $forms));
        $token = '';
        foreach ($forms[0] as $form) {
            if (str_contains($form, 'name="idempresa" value="' . $companyId . '"')) {
                preg_match('/name="multireqtoken" value="([^"]+)"/', $form, $matches);
                $token = html_entity_decode($matches[1] ?? '', ENT_QUOTES);
                break;
            }
        }
        self::assertNotSame('', $token);

        $response = $this->request('POST', '/SelectCompany', [
            'action' => 'select',
            'idempresa' => (string)$companyId,
            'multireqtoken' => $token,
        ]);
        self::assertContains($response['status'], [302, 303]);
    }

    private function serverIsReady(): bool
    {
        $handle = curl_init($this->baseUrl() . '/login');
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
        ]);
        $result = curl_exec($handle);
        $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

        return false !== $result && $status === 200;
    }

    private function setCookie(string $name, string $value): void
    {
        $lines = file($this->cookieJar) ?: [];
        foreach ($lines as $index => $line) {
            $raw = str_starts_with($line, '#HttpOnly_') ? substr($line, strlen('#HttpOnly_')) : $line;
            if (empty($raw) || $raw[0] === '#' || strpos($raw, "\t") === false) {
                continue;
            }
            $parts = explode("\t", rtrim($raw, "\n"));
            if (($parts[5] ?? '') === $name) {
                $parts[6] = urlencode($value);
                $lines[$index] = implode("\t", $parts) . "\n";
            }
        }
        file_put_contents($this->cookieJar, implode('', $lines));
    }
}
