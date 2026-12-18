<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\Base\ControllerPermissions;
use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\Cache;
use FacturaScripts\Core\DbQuery;
use FacturaScripts\Core\Lib\AjaxForms\PurchasesController;
use FacturaScripts\Core\Lib\ExtendedController\ListView;
use FacturaScripts\Core\Lib\Widget\WidgetVariante;
use FacturaScripts\Core\Request;
use FacturaScripts\Core\Response;
use FacturaScripts\Core\Session;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Controller\EditPresupuestoCliente;
use FacturaScripts\Dinamic\Controller\EditPresupuestoProveedor;
use FacturaScripts\Dinamic\Lib\AjaxForms\PurchasesModalHTML;
use FacturaScripts\Dinamic\Lib\AjaxForms\SalesModalHTML;
use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\Cliente;
use FacturaScripts\Dinamic\Model\CodeModel;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\MultiCompanyDemoRecord;
use FacturaScripts\Dinamic\Model\PresupuestoCliente;
use FacturaScripts\Dinamic\Model\PresupuestoProveedor;
use FacturaScripts\Dinamic\Model\Producto;
use FacturaScripts\Dinamic\Model\ProductoProveedor;
use FacturaScripts\Dinamic\Model\Proveedor;
use FacturaScripts\Dinamic\Model\Stock;
use FacturaScripts\Dinamic\Model\Variante;
use FacturaScripts\Plugins\MultiCompany\Lib\Catalog;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyFormBinding;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyScope;
use FacturaScripts\Plugins\MultiCompany\Lib\DemoData;
use PHPUnit\Framework\TestCase;

final class CatalogTest extends TestCase
{
    use HttpTestClient;
    use MultiCompanyFixtures;

    private $controller;

    protected function setUp(): void
    {
        $this->setUpFixtures();
        $this->controller = Session::get('controllerName');
        Session::set('controllerName', 'EditFacturaCliente');
    }

    protected function tearDown(): void
    {
        Session::set('controllerName', $this->controller);
        $this->tearDownFixtures();
        if (is_string($this->cookieJar) && is_file($this->cookieJar)) {
            unlink($this->cookieJar);
        }
    }

    public static function catalogs(): array
    {
        return [
            [Cliente::class, 'codcliente', 'nombre'],
            [Proveedor::class, 'codproveedor', 'nombre'],
            [Producto::class, 'idproducto', 'descripcion'],
        ];
    }

    /** @dataProvider catalogs */
    #[\PHPUnit\Framework\Attributes\DataProvider('catalogs')]
    public function testVisibilityAndRecovery(string $class, string $key, string $description): void
    {
        $a = (int)$this->createCompany('CGA')->idempresa;
        $b = (int)$this->createCompany('CGB')->idempresa;
        $prefix = 'Catalog' . $a . 'X';
        $legacy = $this->record($class, $description, $prefix . 'Old');
        $this->useCompanyContext($a, 'tester', true);
        $first = $this->record($class, $description, $prefix . 'A');
        $shared = $this->record($class, $description, $prefix . 'Shared');
        $this->useCompanyContext($b, 'tester', false);
        $second = $this->record($class, $description, $prefix . 'B');
        self::assertTrue(Catalog::assign($shared, true));
        self::assertTrue(Catalog::assign($shared, true));
        self::assertTrue(Catalog::contains($shared));
        self::assertFalse(Catalog::contains($first));
        self::assertFalse(Catalog::contains($legacy));
        self::assertSame(2, DbQuery::table('multicompany_catalog')->whereEq($key, $shared->id())->count());

        foreach ([$a => $first, $b => $second] as $company => $own) {
            $this->useCompanyContext($company, 'tester', $company === $a);
            $expected = [(string)$own->id(), (string)$shared->id()];
            $list = new ListView('List' . $own->modelClassName(), 'Catalog', $class, '');
            self::assertTrue(CompanyScope::prepareView($list));
            $list->loadData('', [Where::like($description, $prefix)]);
            self::assertSame(2, $list->count);
            self::assertEqualsCanonicalizing($expected, array_map('strval', array_column($list->cursor, $key)));
            $results = CodeModel::search($class::tableName(), $key, $description, $prefix);
            self::assertEqualsCanonicalizing($expected, array_map('strval', array_column($results, 'code')));
            $model = $own->modelClassName();
            $results = CodeModel::search($model, $key, $description, $prefix);
            self::assertEqualsCanonicalizing($expected, array_map('strval', array_column($results, 'code')));
            $results = CodeModel::all($model, $key, $description, false);
            self::assertEqualsCanonicalizing($expected, array_map('strval', array_column($results, 'code')));
            self::assertSame('', (new CodeModel())->get($model, $key, $legacy->id(), $description)->code);
            if (Producto::class === $class) {
                $results = (new Variante())->codeModelSearch($prefix, 'referencia');
                $references = [$own->referencia, $shared->referencia];
                self::assertEqualsCanonicalizing($references, array_column($results, 'code'));
            } else {
                $results = $own->codeModelSearch($prefix);
                self::assertEqualsCanonicalizing($expected, array_map('strval', array_column($results, 'code')));
            }
        }

        self::assertTrue(Catalog::assign($legacy, true));
        self::assertTrue(Catalog::contains($legacy));
        self::assertFalse($shared->delete());
        self::assertFalse($first->delete());
        self::assertTrue(Catalog::assign($shared, false));
        self::assertFalse(Catalog::contains($shared));
        self::assertNotNull($class::find($shared->id()));
        $this->useCompanyContext($a, 'tester', false);
        self::assertTrue(Catalog::contains($shared));
        self::assertFalse(Catalog::contains($legacy));
        CompanyContext::reset();
        self::assertFalse(Catalog::assign($shared, false));
        self::assertSame(4, $class::count([Where::like($description, $prefix)]));
        self::assertTrue($first->delete());
        self::assertSame(0, DbQuery::table('multicompany_catalog')->whereEq($key, $first->id())->count());
    }

    /** @dataProvider catalogs */
    #[\PHPUnit\Framework\Attributes\DataProvider('catalogs')]
    public function testNativeCatalogActions(string $class, string $key, string $description): void
    {
        if (!function_exists('curl_init') || !$this->serverIsReady()) {
            self::assertFalse((bool)getenv('MC_REQUIRE_HTTP'), 'The FacturaScripts server is not available');
            self::markTestSkipped('HTTP tests disabled');
        }

        $this->cookieJar = tempnam(sys_get_temp_dir(), 'mc-cookies-');
        $user = $this->createAdminUser();
        $a = (int)$this->createCompany('CGA')->idempresa;
        $b = (int)$this->createCompany('CGB')->idempresa;
        $prefix = 'Catalog' . $a . 'X';
        $legacy = $this->record($class, $description, $prefix . 'Old');
        $this->useCompanyContext($a, $user->nick, true);
        $own = $this->record($class, $description, $prefix . 'Own');
        $this->login($user->nick, 'Demo1234!');
        $this->selectCompany($a);
        $name = $legacy->modelClassName();
        $list = '/List' . $name;
        $edit = '/Edit' . $name . '?code=' . urlencode((string)$legacy->id());
        $form = $this->pageToken($list);
        self::assertSame(200, $form['page']['status']);
        self::assertStringContainsString('mc_catalog=all', $form['page']['body']);
        self::assertStringContainsString($own->{$description}, $form['page']['body']);
        self::assertStringNotContainsString($legacy->{$description}, $form['page']['body']);
        $export = $this->request('POST', $list, [
            'action' => 'export', 'option' => 'CSV', 'activetab' => 'List' . $name,
        ] + $form['fields']);
        self::assertStringContainsString($own->{$description}, $export['body']);
        self::assertStringNotContainsString($legacy->{$description}, $export['body']);
        $all = $this->request('GET', $list . '?mc_catalog=all');
        self::assertStringContainsString($legacy->{$description}, $all['body']);
        $form = $this->pageToken($edit);
        self::assertStringContainsString('mc-link', $form['page']['body']);
        self::assertStringContainsString('name="' . CompanyFormBinding::FIELD . '"', $form['page']['body']);
        $data = ['code' => $legacy->{$key}, 'activetab' => 'Edit' . $name, CompanyFormBinding::FIELD => (string)$a];
        $this->request('POST', $edit, ['action' => 'mc-link'] + $data + $form['fields']);
        self::assertTrue(Catalog::contains($legacy));
        $form = $this->pageToken($edit);
        self::assertStringContainsString('mc-unlink', $form['page']['body']);
        $this->request('POST', $edit, ['action' => 'mc-unlink'] + $data + $form['fields']);
        self::assertFalse(Catalog::contains($legacy));
        self::assertNotNull($class::find($legacy->id()));

        $form = $this->pageToken($edit);
        $this->selectCompany($b);
        $stale = $this->request('POST', $edit, ['action' => 'mc-link'] + $data + $form['fields']);
        self::assertSame(403, $stale['status']);
        self::assertSame(0, DbQuery::table(Catalog::TABLE)->whereEq($key, $legacy->id())->count());
    }

    public function testRemovingAProductOrDisablingStockPreservesOtherWarehouses(): void
    {
        DemoData::install();
        $a = $this->demoCompanyId('atlantico');
        $b = $this->demoCompanyId('norte');
        $this->useCompanyContext($a, 'tester', true);
        $product = $this->record(Producto::class, 'descripcion', 'Inventory' . $a);
        $variant = new Variante();
        $variant->idproducto = $product->idproducto;
        $variant->referencia = $product->referencia . 'B';
        self::assertTrue($variant->save());
        $this->cleanup[] = $variant;
        $this->useCompanyContext($b, 'tester');
        self::assertTrue(Catalog::assign($product, true));
        $stock = new Stock();
        $stock->codalmacen = Almacen::findWhere([Where::eq('idempresa', $b)])->codalmacen;
        $stock->idproducto = $product->idproducto;
        $stock->referencia = $variant->referencia;
        $stock->cantidad = 7;
        self::assertTrue($stock->save());
        $this->cleanup[] = $stock;

        $this->useCompanyContext($a, 'tester', true);
        $product = Producto::find($product->idproducto);
        self::assertEquals(7, $product->stockfis);
        $product->nostock = true;
        self::assertFalse($product->save());
        self::assertFalse(Producto::find($product->idproducto)->nostock);
        self::assertFalse($variant->delete());
        $this->useCompanyContext($b, 'tester');
        self::assertTrue(Catalog::assign($product, false));
        $this->useCompanyContext($a, 'tester', true);
        self::assertFalse($product->delete());
        self::assertEquals(7, Stock::find($stock->idstock)->cantidad);

        $this->useCompanyContext($b, 'tester');
        self::assertTrue($product->save());
        self::assertNull(Stock::find($stock->idstock));
    }

    public function testProductAndItsLinkFollowTheCallersTransaction(): void
    {
        $company = $this->createCompany('CGR');
        $this->useCompanyContext((int)$company->idempresa, 'tester', true);
        $db = new DataBase();
        $db->connect();
        self::assertTrue($db->beginTransaction());
        try {
            $product = $this->record(Producto::class, 'descripcion', 'Rollback' . $company->idempresa);
            self::assertTrue(Catalog::contains($product));
            self::assertTrue($db->inTransaction());
        } finally {
            if ($db->inTransaction()) {
                $db->rollback();
            }
        }

        self::assertNull(Producto::find($product->idproducto));
        self::assertFalse(Catalog::contains($product));
    }

    public function testNativeDocumentSelectors(): void
    {
        $user = $this->createAdminUser();
        $this->loginAs($user);
        $companies = [(int)$this->createCompany('CGA')->idempresa, (int)$this->createCompany('CGB')->idempresa];
        $prefix = 'Pick' . $companies[0] . 'X';
        $products = [];
        foreach ($companies as $index => $company) {
            $this->useCompanyContext($company, $user->nick, true);
            $this->record(Cliente::class, 'nombre', $prefix . 'Customer' . $index);
            $this->record(Proveedor::class, 'nombre', $prefix . 'Supplier' . $index);
            $products[] = $this->record(Producto::class, 'descripcion', $prefix . 'Product' . $index);
        }
        foreach ($companies as $index => $company) {
            $this->useCompanyContext($company, $user->nick, true);
            $expected = $products[$index]->referencia;
            $other = $products[1 - $index]->referencia;
            $widget = new WidgetVariante(['fieldname' => 'referencia', 'type' => 'variante', 'children' => []]);
            $variants = $widget->variantes($prefix);
            self::assertSame([$expected], array_column($variants, 'referencia'));
            $documents = [
                SalesModalHTML::class => new PresupuestoCliente(),
                PurchasesModalHTML::class => new PresupuestoProveedor(),
            ];
            foreach ($documents as $modal => $doc) {
                $party = $doc instanceof PresupuestoCliente ? 'Customer' : 'Supplier';
                $modal::apply($doc, ['fp_query' => $prefix, 'fp_orden' => 'desc_asc']);
                $html = $modal::render($doc, 'test');
                self::assertStringContainsString($prefix . $party . $index, $html);
                self::assertStringNotContainsString($prefix . $party . (1 - $index), $html);
                self::assertStringContainsString('data-reference="' . $expected . '"', $html);
                self::assertStringNotContainsString('data-reference="' . $other . '"', $html);
                $modal::apply($doc, ['fp_query' => $other]);
                self::assertStringNotContainsString('data-reference=', $modal::renderProductList());
                $modal::apply($doc, []);
            }
        }
    }

    public function testSharedCustomerHasADifferentLastPriceInEachCompany(): void
    {
        DemoData::install();
        $prices = ['atlantico' => 111.11, 'norte' => 333.33];
        foreach ($prices as $key => $amount) {
            $invoice = FacturaCliente::find(MultiCompanyDemoRecord::findRecord('invoice', $key)->idrecord);
            $this->useCompanyContext((int)$invoice->idempresa, 'tester', true);
            SalesModalHTML::apply($invoice, ['fp_vendido' => '1', 'fp_orden' => 'price_desc']);
            $html = SalesModalHTML::renderProductList();
            self::assertStringContainsString('data-reference="MC-DEMO-001"', $html);
            foreach ($prices as $value) {
                $formatted = str_replace(' ', '&nbsp;', Tools::money($value));
                self::assertSame($value === $amount, str_contains($html, $formatted));
            }
            SalesModalHTML::apply($invoice, []);
        }
    }

    public function testOwnerPermissionsAreAppliedToRecentCustomers(): void
    {
        $user = $this->createUser();
        $this->loginAs($user);
        $company = $this->createCompany('CGA');
        $this->useCompanyContext((int)$company->idempresa, $user->nick);
        $customer = $this->record(Cliente::class, 'nombre', 'OnlyOwner' . $company->idempresa);
        $saved = Session::get('permissions');
        $permissions = new ControllerPermissions();
        Session::set('permissions', $permissions);
        try {
            $doc = new PresupuestoCliente();
            $permissions->set(true, 99, false, true, true);
            self::assertStringNotContainsString($customer->nombre, SalesModalHTML::render($doc, 'test'));
            $permissions->set(true, 99, false, true, false);
            self::assertStringContainsString($customer->nombre, SalesModalHTML::render($doc, 'test'));
        } finally {
            Session::set('permissions', $saved);
        }
    }

    public function testDocumentActionsUseTheCatalogBeforeRendering(): void
    {
        $user = $this->createAdminUser();
        $this->loginAs($user);
        $a = (int)$this->createCompany('CGA')->idempresa;
        $b = (int)$this->createCompany('CGB')->idempresa;
        $prefix = 'Ajax' . $a . 'X';
        foreach ([$a => 'Own', $b => 'Other'] as $company => $suffix) {
            $this->useCompanyContext($company, $user->nick, true);
            $customer = $this->record(Cliente::class, 'nombre', $prefix . 'Customer' . $suffix);
            $supplier = $this->record(Proveedor::class, 'nombre', $prefix . 'Supplier' . $suffix);
            $product = $this->record(Producto::class, 'descripcion', $prefix . 'Product' . $suffix);
            $link = new ProductoProveedor();
            $link->codproveedor = $supplier->id();
            $link->referencia = $product->referencia;
            $link->refproveedor = 'REF' . $prefix . $suffix;
            $link->precio = 19.50;
            self::assertTrue($link->save());
            $this->cleanup[] = $link;
        }

        $this->useCompanyContext($a, $user->nick, true);
        $cache = 'model-Cliente-sales-modal-' . $user->nick;
        Cache::set($cache, [$customer]);
        try {
            $controllers = [EditPresupuestoCliente::class => 'Customer', EditPresupuestoProveedor::class => 'Supplier'];
            foreach ($controllers as $class => $party) {
                $controller = $this->documentAction($class, 'find-product', [
                    'data' => json_encode(['fp_query' => $prefix, 'fp_orden' => 'stock_desc']),
                ], $json);
                $reference = strtoupper($prefix . 'Product');
                self::assertStringContainsString('data-reference="' . $reference . 'OWN"', $json['products']);
                self::assertStringNotContainsString('data-reference="' . $reference . 'OTHER"', $json['products']);
                $method = 'Customer' === $party ? 'renderSalesForm' : 'renderPurchasesForm';
                $form = $controller->{$method}($controller->getModel(), []);
                self::assertStringContainsString($prefix . $party . 'Own', $form);
                self::assertStringNotContainsString($prefix . $party . 'Other', $form);
                $find = 'find-' . strtolower($party);
                $this->documentAction($class, $find, ['term' => $prefix], $json);
                self::assertCount(1, $json);
                self::assertStringContainsString($prefix . $party . 'Own', reset($json));
                if (method_exists(SalesModalHTML::class, 'renderCustomerList')) {
                    foreach (['', $prefix] as $query) {
                        $this->documentAction($class, $find . '-list', ['query' => $query], $json);
                        self::assertStringContainsString($prefix . $party . 'Own', strip_tags($json['html']));
                        self::assertStringNotContainsString($prefix . $party . 'Other', strip_tags($json['html']));
                    }
                }
            }
            if (method_exists(PurchasesController::class, 'autocompleteSupplierReference')) {
                $this->documentAction(EditPresupuestoProveedor::class, 'autocomplete-product', [
                    'term' => 'REF' . $prefix,
                ], $json);
                self::assertSame(['REF' . $prefix . 'Own'], array_column($json, 'refproveedor'));
            }
            self::assertSame($customer->id(), Cache::get($cache)[0]->id());
            self::assertCount(2, Cliente::all([Where::like('nombre', $prefix)]));
        } finally {
            Cache::delete($cache);
        }
    }

    private function documentAction(string $class, string $action, array $fields, &$json)
    {
        $name = (new \ReflectionClass($class))->getShortName();
        $controller = new $class($name, '/' . $name);
        $controller->request = new Request(['request' => ['action' => $action] + $fields]);
        $permissions = new ControllerPermissions();
        $permissions->set(true, 99, true, true);
        $response = new Response();
        $response->disableSend(true);
        $controller->privateCore($response, Session::user(), $permissions);
        $json = json_decode($response->getContent(), true);
        self::assertIsArray($json, $action);
        return $controller;
    }

    private function record(string $class, string $description, string $value)
    {
        $record = new $class();
        $record->{$description} = $value;
        if ($record instanceof Producto) {
            $record->referencia = strtoupper($value);
        } else {
            $record->cifnif = '';
        }
        self::assertTrue($record->save(), $value);
        $this->cleanup[] = $record;
        return $record;
    }
}
