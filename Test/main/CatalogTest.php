<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\DbQuery;
use FacturaScripts\Core\Lib\ExtendedController\ListView;
use FacturaScripts\Core\Session;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Cliente;
use FacturaScripts\Dinamic\Model\CodeModel;
use FacturaScripts\Dinamic\Model\Producto;
use FacturaScripts\Dinamic\Model\Proveedor;
use FacturaScripts\Dinamic\Model\Variante;
use FacturaScripts\Plugins\MultiCompany\Lib\Catalog;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyFormBinding;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyScope;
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
