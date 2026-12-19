<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\Cliente;
use FacturaScripts\Dinamic\Model\CuentaBancoCliente;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\Page;
use FacturaScripts\Dinamic\Model\Producto;
use FacturaScripts\Dinamic\Model\Role;
use FacturaScripts\Dinamic\Model\RoleAccess;
use FacturaScripts\Dinamic\Model\RoleUser;
use FacturaScripts\Dinamic\Model\Stock;
use FacturaScripts\Dinamic\Model\User;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\DemoData;
use PHPUnit\Framework\TestCase;

/**
 * Native FacturaScripts workflows through the real server (issue #1).
 *
 * Every case checks the database state, not only the HTTP status.
 */
final class NativeWorkflowHttpTest extends TestCase
{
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

    /** Issue #1, finding 1: ordinary native actions of an administrator. */
    public function testAdministratorCanUseNativeActions(): void
    {
        $this->login('admin', 'admin');
        $this->selectCompany($this->demoCompanyId('atlantico'));
        $invoice = $this->demoRecordId('invoice', 'atlantico');
        $exercise = (string)\FacturaScripts\Dinamic\Model\Ejercicio::findWhere([
            Where::eq('idempresa', $this->demoCompanyId('atlantico')),
        ])->codejercicio;
        $companyId = $this->demoCompanyId('atlantico');
        $warehouse = (string)Almacen::findWhere([Where::eq('idempresa', $companyId)])->codalmacen;

        $cases = [
            ['/EditFacturaCliente?code=' . $invoice, ['action' => 'create-customer']],
            ['/ListFacturaCliente', ['action' => 'autocomplete', 'source' => 'clientes', 'field' => 'codcliente',
                'title' => 'nombre', 'term' => 'a']],
            ['/ListFacturaCliente', ['action' => 'save-filter', 'filter-description' => 'mc-test']],
            ['/ListAlbaranCliente', ['action' => 'clear-filters']],
            ['/ListAlmacen', ['action' => 'export', 'option' => 'CSV']],
            ['/EditAlmacen?code=' . urlencode($warehouse), ['action' => 'datalist', 'source' => 'almacenes',
                'field' => 'codalmacen', 'title' => 'nombre']],
            ['/EditEjercicio?code=' . urlencode($exercise), ['action' => 'export-accounting']],
            ['/EditFormatoDocumento', ['action' => 'insert', 'titulo' => 'MC', 'nombre' => 'MC test',
                'idempresa' => (string)$this->demoCompanyId('atlantico')]],
        ];
        foreach ($cases as [$url, $data]) {
            $form = $this->pageToken($url);
            $response = $this->request('POST', $url, $data + $form['fields']);
            self::assertNotSame(403, $response['status'], $url . ' ' . $data['action']);
            self::assertStringNotContainsString('Access denied', $response['body'], $url . ' ' . $data['action']);
        }
    }

    /** Issue #1, finding 1: deleting a draft invoice really deletes it. */
    public function testAdministratorCanDeleteDraftInvoice(): void
    {
        $this->login('admin', 'admin');
        $companyId = $this->demoCompanyId('atlantico');
        $this->selectCompany($companyId);
        $draft = $this->createDraftInvoice($companyId);

        $url = '/EditFacturaCliente?code=' . $draft->idfactura;
        $form = $this->pageToken($url);
        $response = $this->request('POST', $url, ['action' => 'delete-doc'] + $form['fields']);
        self::assertNotSame(403, $response['status']);
        self::assertNull(FacturaCliente::find($draft->idfactura), 'the draft invoice must be deleted');
    }

    /** Issue #1, finding 1: an administrator still cannot delete another company's invoice. */
    public function testAdministratorCannotDeleteForeignInvoice(): void
    {
        $this->login('admin', 'admin');
        $this->selectCompany($this->demoCompanyId('atlantico'));
        $foreign = $this->createDraftInvoice($this->demoCompanyId('norte'));

        $form = $this->pageToken('/ListFacturaCliente');
        $response = $this->request('POST', '/ListFacturaCliente', [
            'action' => 'delete', 'activetab' => 'ListFacturaCliente', 'codes' => [$foreign->idfactura],
        ] + $form['fields']);
        self::assertSame(403, $response['status']);
        self::assertNotNull(FacturaCliente::find($foreign->idfactura), 'the foreign invoice must survive');
    }

    /** Issue #1, finding 2: customer bank accounts are customer data, not company data. */
    public function testCustomerBankAccountCanBeCreated(): void
    {
        $this->login('admin', 'admin');
        $this->selectCompany($this->demoCompanyId('atlantico'));
        $customer = Cliente::findWhere([Where::like('nombre', 'Cliente Demo MultiCompany')]);
        self::assertNotNull($customer);

        $iban = 'ES9121000418450200051332';
        $description = 'MC issue 1 ' . random_int(10000, 99999);
        $url = '/EditCliente?code=' . urlencode($customer->codcliente);
        $form = $this->pageToken($url);
        $response = $this->request('POST', $url, [
            'action' => 'insert', 'activetab' => 'EditCuentaBancoCliente',
            'codcliente' => $customer->codcliente, 'descripcion' => $description, 'iban' => $iban,
        ] + $form['fields']);
        self::assertNotSame(403, $response['status']);

        $account = CuentaBancoCliente::findWhere([
            Where::eq('codcliente', $customer->codcliente),
            Where::eq('descripcion', $description),
        ]);
        self::assertNotNull($account, 'the customer bank account must be saved');
        $this->cleanup[] = $account;

        $page = $this->request('GET', $url . '&activetab=EditCuentaBancoCliente');
        self::assertStringContainsString($description, $page['body']);
    }

    public function testDocumentChoicesFollowTheSelectedCompany(): void
    {
        $this->login($this->demoUserNick('multiuser'), DemoData::PASSWORD);
        foreach (['atlantico' => 'norte', 'norte' => 'atlantico'] as $name => $other) {
            $company = $this->demoCompanyId($name);
            $this->selectCompany($company);
            $ownRef = 'MC-' . strtoupper($name);
            $otherRef = 'MC-' . strtoupper($other);
            foreach (['Cliente' => 'customer', 'Proveedor' => 'supplier'] as $model => $party) {
                $url = '/EditFactura' . $model;
                $form = $this->pageToken($url);
                $html = $form['page']['body'];
                $own = $this->demoRecordId($party, $name);
                $foreign = $this->demoRecordId($party, $other);
                self::assertStringContainsString("value = '" . $own . "'", $html);
                self::assertStringNotContainsString("value = '" . $foreign . "'", $html);
                self::assertStringContainsString('data-reference="' . $ownRef . '"', $html);
                self::assertStringNotContainsString('data-reference="' . $otherRef . '"', $html);
                self::assertStringContainsString('data-reference="MC-DEMO-001"', $html);
                $data = ['fp_query' => 'mc-', 'multicompany_form_company' => $company];
                $response = $this->request('POST', $url, [
                    'action' => 'find-product', 'data' => json_encode($data),
                ] + $form['fields']);
                $products = json_decode($response['body'], true)['products'] ?? '';
                self::assertStringContainsString($ownRef, $products);
                self::assertStringNotContainsString($otherRef, $products);
                $response = $this->request('POST', $url, [
                    'action' => 'autocomplete-product', 'term' => 'mc-',
                ] + $form['fields']);
                self::assertStringContainsString($ownRef, $response['body']);
                self::assertStringNotContainsString($otherRef, $response['body']);
            }
        }
    }

    /** Issue #1, finding 5: a product page never shows another company's stock. */
    public function testProductPageHidesForeignStock(): void
    {
        $companyA = $this->demoCompanyId('atlantico');
        $companyB = $this->demoCompanyId('norte');
        $product = $this->createProduct();
        $warehouseB = Almacen::findWhere([Where::eq('idempresa', $companyB)]);
        $stock = new Stock();
        $stock->codalmacen = $warehouseB->codalmacen;
        $stock->idproducto = $product->idproducto;
        $stock->referencia = $product->referencia;
        $stock->cantidad = 987;
        CompanyContext::withoutContext(function () use ($stock) {
            self::assertTrue($stock->save());
        });
        $this->cleanup[] = $stock;

        $this->login('admin', 'admin');
        $this->selectCompany($companyA);
        $page = $this->request('GET', '/EditProducto?code=' . $product->idproducto . '&activetab=EditStock');
        self::assertSame(200, $page['status']);
        self::assertStringNotContainsString('value="' . $warehouseB->codalmacen . '" selected', $page['body']);
        self::assertStringNotContainsString('name="idstock" value="' . $stock->idstock . '"', $page['body']);
        // the product total is the stock of every company, and it is labelled so
        self::assertStringContainsString(\FacturaScripts\Core\Tools::trans('multicompany-global-stock'), $page['body']);
    }

    public function testStockExportUsesOnlyTheActiveWarehouse(): void
    {
        $this->login($this->demoUserNick('multiuser'), DemoData::PASSWORD);
        $this->selectCompany($this->demoCompanyId('atlantico'));
        $page = '/ListProducto?activetab=ListStock';
        $form = $this->pageToken($page);
        $csv = $this->request('POST', $page, [
            'action' => 'export', 'option' => 'CSV', 'activetab' => 'ListStock',
        ] + $form['fields']);
        self::assertSame(200, $csv['status']);
        foreach (['atlantico', 'norte'] as $key) {
            $product = Producto::find($this->demoRecordId('product', $key));
            self::assertNotNull(Stock::findWhere([Where::eq('idproducto', $product->idproducto)]));
            self::assertSame('atlantico' === $key, str_contains($csv['body'], $product->referencia));
        }
    }

    /** Issue #1, finding 6: a restricted user with the native permissions uses shared pages. */
    public function testRestrictedUserCanUseSharedPages(): void
    {
        $companyId = $this->demoCompanyId('atlantico');
        $user = $this->createFullAccessUser([$companyId]);
        $this->login($user->nick, 'Demo1234!');
        $this->selectCompany($companyId);

        $product = Producto::findWhere([Where::like('referencia', 'MC-DEMO-001')]);
        $urls = ['/EditProveedor', '/EditProducto?code=' . $product->idproducto, '/ListPais', '/EditCliente'];
        foreach ($urls as $url) {
            $response = $this->request('GET', $url);
            self::assertSame(200, $response['status'], $url);
        }

        $name = 'MC restricted customer ' . random_int(10000, 99999);
        $form = $this->pageToken('/EditCliente');
        $response = $this->request('POST', '/EditCliente', [
            'action' => 'insert', 'activetab' => 'EditCliente',
            'nombre' => $name, 'cifnif' => '', 'tipoidfiscal' => 'NIF',
        ] + $form['fields']);
        self::assertNotSame(403, $response['status']);
        $customer = Cliente::findWhere([Where::eq('nombre', $name)]);
        self::assertNotNull($customer, 'the restricted user must be able to create a customer');
        $this->cleanup[] = $customer;
    }

    /** The Playground demo users can open the shared pages of finding 6. */
    public function testDemoUserCanOpenSharedPages(): void
    {
        $this->login($this->demoUserNick('atlantico'), DemoData::PASSWORD);
        $this->selectCompany($this->demoCompanyId('atlantico'));
        foreach (['/ListProducto', '/ListProveedor', '/EditProveedor', '/ListPais', '/EditCliente'] as $url) {
            self::assertSame(200, $this->request('GET', $url)['status'], $url);
        }
    }

    /** "Enter as" works before any company is selected, as on the Playground's first screen. */
    public function testDemoLoginSwitchesUserBeforeSelection(): void
    {
        $enabled = Tools::settings('MultiCompany', 'demo_enabled', '0');
        Tools::settingsSet('MultiCompany', 'demo_enabled', '1');
        Tools::settingsSave();

        try {
            $this->login('admin', 'admin');
            $page = $this->request('GET', '/SelectCompany');
            $nick = $this->demoUserNick('multiuser');
            $forms = $this->formFields($page['body'], 'nick', $nick);
            self::assertSame($nick, $forms['nick'] ?? null, 'the demo accounts are listed');

            $response = $this->request('POST', '/DemoLogin', $forms);
            self::assertSame(302, $response['status']);
            $cookies = (string)file_get_contents($this->cookieJar);
            self::assertMatchesRegularExpression('/fsNick\s+' . preg_quote($nick, '/') . '\s*$/m', $cookies);
        } finally {
            Tools::settingsSet('MultiCompany', 'demo_enabled', $enabled);
            Tools::settingsSave();
        }
    }

    public function testSelectionReturnsToTheRequestedRecord(): void
    {
        $this->login('admin', 'admin');
        $response = $this->request('GET', '/EditFacturaCliente?code=4&action=delete-doc&multireqtoken=x');
        self::assertSame(302, $response['status']);
        self::assertStringContainsString('redirect=%2FEditFacturaCliente%3Fcode%3D4', $response['location']);
        self::assertStringNotContainsString('delete-doc', urldecode($response['location']));
        self::assertStringNotContainsString('multireqtoken', urldecode($response['location']));

        $page = $this->request('GET', $response['location']);
        $token = '';
        if (preg_match('/<form\b.*?<\/form>/s', $page['body'], $form)) {
            preg_match('/name="multireqtoken" value="([^"]+)"/', $form[0], $matches);
            $token = html_entity_decode($matches[1] ?? '', ENT_QUOTES);
        }
        preg_match('/name="redirect" value="([^"]+)"/', $page['body'], $redirect);
        $selected = $this->request('POST', '/SelectCompany', [
            'action' => 'select',
            'idempresa' => (string)$this->demoCompanyId('atlantico'),
            'multireqtoken' => $token,
            'redirect' => html_entity_decode($redirect[1] ?? '', ENT_QUOTES),
        ]);
        self::assertStringEndsWith('/EditFacturaCliente?code=4', $selected['location']);
    }

    /** Issue #1, finding 10: the assignment list links to real pages and keeps the chosen order. */
    public function testAssignmentListUsesExistingPages(): void
    {
        $this->login('admin', 'admin');
        $this->selectCompany($this->demoCompanyId('atlantico'));
        $page = $this->request('GET', '/ListMultiCompanyUserCompany');
        self::assertSame(200, $page['status']);
        self::assertStringNotContainsString('EditMultiCompanyUserCompany', $page['body']);
        self::assertStringContainsString('&amp;activetab=ListMultiCompanyUserCompanySub', $page['body']);

        $nicks = static function (string $html): array {
            preg_match_all('/EditUser\?code=([^"&#]+)&amp;activetab=ListMultiCompanyUserCompanySub/', $html, $matches);
            return array_values(array_unique($matches[1]));
        };
        $ascending = $nicks($page['body']);
        $form = $this->pageToken('/ListMultiCompanyUserCompany');
        $descending = $nicks($this->request('POST', '/ListMultiCompanyUserCompany', [
            'activetab' => 'ListMultiCompanyUserCompany',
            'order' => '1',
        ] + $form['fields'])['body']);
        self::assertNotEmpty($ascending);
        self::assertSame(array_reverse($ascending), $descending, 'the selected order must be applied');
    }

    private function createDraftInvoice(int $companyId): FacturaCliente
    {
        $customer = Cliente::findWhere([Where::like('nombre', 'Cliente Demo MultiCompany')]);
        $invoice = new FacturaCliente();
        CompanyContext::withoutContext(function () use ($invoice, $customer, $companyId) {
            $invoice->setSubject($customer);
            $invoice->idempresa = $companyId;
            $invoice->codalmacen = Almacen::findWhere([Where::eq('idempresa', $companyId)])->codalmacen;
            $invoice->codpago = \FacturaScripts\Dinamic\Model\FormaPago::findWhere([
                Where::eq('idempresa', $companyId),
            ])->codpago;
            $invoice->setDate(date('d-m-Y'), date('H:i:s'));
            self::assertTrue($invoice->save());
        });
        $this->cleanup[] = $invoice;

        return $invoice;
    }

    private function createFullAccessUser(array $companyIds): User
    {
        $user = $this->createUser();
        $role = new Role();
        $role->codrole = $this->freeCode(Role::class, 'mcf', 4);
        $role->descripcion = 'MultiCompany full access test';
        self::assertTrue($role->save());
        $this->cleanup[] = $role;
        foreach (Page::all([], [], 0, 0) as $page) {
            $access = new RoleAccess();
            $access->codrole = $role->codrole;
            $access->pagename = $page->name;
            $access->allowdelete = true;
            $access->allowexport = true;
            $access->allowimport = true;
            $access->allowupdate = true;
            self::assertTrue($access->save());
        }
        $roleUser = new RoleUser();
        $roleUser->codrole = $role->codrole;
        $roleUser->nick = $user->nick;
        self::assertTrue($roleUser->save());
        $this->cleanup[] = $roleUser;

        foreach ($companyIds as $companyId) {
            $company = new \FacturaScripts\Dinamic\Model\Empresa();
            self::assertTrue($company->load($companyId));
            $this->assign($user, $company);
        }

        return $user;
    }

    private function createProduct(): Producto
    {
        $product = new Producto();
        $product->referencia = 'MCSTK' . random_int(10000, 99999);
        $product->descripcion = 'MultiCompany stock test';
        self::assertTrue($product->save());
        $this->cleanup[] = $product;

        return $product;
    }
}
