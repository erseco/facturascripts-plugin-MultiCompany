<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\Asiento;
use FacturaScripts\Dinamic\Model\CuentaBanco;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\FacturaProveedor;
use FacturaScripts\Dinamic\Model\FormaPago;
use FacturaScripts\Dinamic\Model\SecuenciaDocumento;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyFormBinding;
use FacturaScripts\Plugins\MultiCompany\Lib\DemoData;
use PHPUnit\Framework\TestCase;

/**
 * A form opened in company A and submitted after switching to company B in
 * another tab must never create or change a record of company B.
 *
 * The forms are the native ones: their fields are read from the page that the
 * server rendered in company A, the way a browser would keep them.
 */
final class StaleFormHttpTest extends TestCase
{
    use DocumentFixtures;
    use HttpTestClient;
    use MultiCompanyFixtures;

    /** @var array<int, array{0: string, 1: string}> table and SQL condition of every record to remove */
    private $created = [];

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
        $dataBase = new DataBase();
        foreach (array_reverse($this->created) as [$table, $where]) {
            $dataBase->exec('DELETE FROM ' . $table . ' WHERE ' . $where);
        }
        CompanyContext::withoutContext(function () {
            $this->tearDownFixtures();
        });
        $this->purgeDocuments();
        if (is_string($this->cookieJar) && is_file($this->cookieJar)) {
            unlink($this->cookieJar);
        }
    }

    /**
     * New records of the native edit forms (EditView insert): the form posts
     * the company it was opened in, which is the only one it offers.
     *
     * @dataProvider newRecordForms
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('newRecordForms')]
    public function testStaleNewRecordFormNeverCreatesInTheActiveCompany(
        string $controller,
        string $class,
        string $key,
        array $values
    ): void {
        [$own, $other] = [$this->demoCompanyId('atlantico'), $this->demoCompanyId('norte')];
        $code = $this->uniqueCode($class, $key);
        $values[$key] = $code;
        $user = $this->createFullAccessUser([$own, $other]);
        $this->login($user->nick, 'Demo1234!');
        $this->selectCompany($own);

        $page = $this->request('GET', '/' . $controller);
        self::assertSame(200, $page['status'], $controller);
        $fields = array_merge($this->formFields($page['body'], $key), $values, [
            'action' => 'insert', 'activetab' => $controller,
        ]);
        self::assertSame((string)$own, (string)($fields['idempresa'] ?? ''), $controller . ' posts its company');
        $table = (new $class())->tableName();
        $this->created[] = [$table, $key . ' = ' . (new DataBase())->var2str($code)];

        $this->selectCompany($other);
        $response = $this->request('POST', '/' . $controller, $fields);
        self::assertSame(403, $response['status'], $controller);
        self::assertNull($class::find($code), $controller . ': the stale form must not create anything');

        // back in the company of the form, the same form works
        $this->selectCompany($own);
        $this->request('POST', '/' . $controller, $fields);
        $record = $class::find($code);
        self::assertNotNull($record, $controller . ': the form must work in its own company');
        self::assertSame($own, (int)$record->idempresa);
    }

    public static function newRecordForms(): array
    {
        return [
            'warehouse' => ['EditAlmacen', Almacen::class, 'codalmacen', ['nombre' => 'MC stale warehouse']],
            'payment method' => ['EditFormaPago', FormaPago::class, 'codpago', ['descripcion' => 'MC stale payment']],
            'bank account' => ['EditCuentaBanco', CuentaBanco::class, 'codcuenta', ['descripcion' => 'MC stale bank']],
            'fiscal year' => ['EditEjercicio', Ejercicio::class, 'codejercicio', ['nombre' => 'MC stale year',
                'fechainicio' => '01-01-2041', 'fechafin' => '31-12-2041']],
        ];
    }

    /** New document sequence: identified by its numeric id, so it is checked by company and series. */
    public function testStaleSequenceFormNeverCreatesInTheActiveCompany(): void
    {
        [$own, $other] = [$this->demoCompanyId('atlantico'), $this->demoCompanyId('norte')];
        $user = $this->createFullAccessUser([$own, $other]);
        $this->login($user->nick, 'Demo1234!');
        $this->selectCompany($own);
        $page = $this->request('GET', '/EditSecuenciaDocumento');
        $fields = array_merge($this->formFields($page['body'], 'tipodoc'), [
            'action' => 'insert', 'activetab' => 'EditSecuenciaDocumento', 'tipodoc' => 'PresupuestoProveedor',
            'patron' => 'MCSTALE{NUM}', 'codejercicio' => '',
        ]);
        self::assertSame((string)$own, (string)($fields['idempresa'] ?? ''));
        $this->created[] = ['secuencias_documentos', "patron = 'MCSTALE{NUM}'"];
        $where = [Where::eq('patron', 'MCSTALE{NUM}')];

        $this->selectCompany($other);
        $response = $this->request('POST', '/EditSecuenciaDocumento', $fields);
        self::assertSame(403, $response['status']);
        self::assertSame(0, SecuenciaDocumento::count($where));

        $this->selectCompany($own);
        $this->request('POST', '/EditSecuenciaDocumento', $fields);
        self::assertSame(1, SecuenciaDocumento::count(array_merge($where, [Where::eq('idempresa', $own)])));
    }

    /**
     * New sales and purchase documents and accounting entries are native
     * AjaxForms: they send their fields as JSON and re-render their header
     * with the active company's defaults on every action. A tab opened in A
     * must neither re-render nor save in B.
     *
     * @dataProvider newDocumentForms
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('newDocumentForms')]
    public function testStaleNewDocumentNeverCreatesInTheActiveCompany(
        string $controller,
        string $class,
        string $form,
        string $refresh
    ): void {
        [$own, $other] = [$this->demoCompanyId('atlantico'), $this->demoCompanyId('norte')];
        $user = $this->createFullAccessUser([$own, $other]);
        $this->login($user->nick, 'Demo1234!');
        $this->selectCompany($own);
        $marker = 'MC stale ' . random_int(100000, 999999);
        [$post, $column] = $this->documentPost($controller, $form, $own, $marker);
        self::assertSame((string)$own, $post['data'][CompanyFormBinding::FIELD] ?? '', 'the form carries its company');
        $this->created[] = [(new $class())->tableName(), $column . ' = ' . (new DataBase())->var2str($marker)];

        $before = $class::count([Where::eq('idempresa', $other)]);
        $this->selectCompany($other);
        foreach ([$refresh, 'save-doc'] as $action) {
            $response = $this->request('POST', '/' . $controller, $this->encode($post, $action));
            self::assertSame(403, $response['status'], $controller . ' ' . $action);
        }
        self::assertSame(0, $class::count([Where::eq($column, $marker)]), $controller . ' must not save');
        self::assertSame($before, $class::count([Where::eq('idempresa', $other)]));

        // back in A, the native one-time token asks for the form again: the new one saves in A
        $this->selectCompany($own);
        [$post] = $this->documentPost($controller, $form, $own, $marker);
        $this->request('POST', '/' . $controller, $this->encode($post, 'save-doc'));
        $record = $class::findWhere([Where::eq($column, $marker)]);
        self::assertNotNull($record, $controller . ': the form must work in its own company');
        self::assertSame($own, (int)$record->idempresa);
        self::assertSame($own, (int)Ejercicio::find($record->codejercicio)->idempresa);
    }

    public static function newDocumentForms(): array
    {
        return [
            'sales invoice' => ['EditFacturaCliente', FacturaCliente::class, 'salesForm', 'set-customer'],
            'purchase invoice' => ['EditFacturaProveedor', FacturaProveedor::class, 'purchasesForm', 'set-supplier'],
            'accounting entry' => ['EditAsiento', Asiento::class, 'accEntryForm', 'recalculate'],
        ];
    }

    /**
     * The fields of the native form rendered in the company, completed as the
     * user would after choosing the customer or supplier there.
     *
     * @return array{0: array, 1: string}
     */
    private function documentPost(string $controller, string $form, int $companyId, string $marker): array
    {
        $page = $this->request('GET', '/' . $controller);
        self::assertSame(200, $page['status']);
        $data = $this->formFields($page['body'], $form);
        $token = $data['multireqtoken'] ?? '';
        if ('EditAsiento' === $controller) {
            $data = array_merge($data, ['idempresa' => (string)$companyId, 'fecha' => date('Y-m-d'),
                'concepto' => $marker]);
            return [['multireqtoken' => $token, 'data' => $data], 'concepto'];
        }

        $subject = 'EditFacturaCliente' === $controller
            ? ['codcliente' => $this->demoRecordId('customer', 'demo')]
            : ['codproveedor' => $this->demoRecordId('supplier', 'demo')];
        $data = array_merge($data, $subject, [
            'codalmacen' => Almacen::findWhere([Where::eq('idempresa', $companyId)])->codalmacen,
            'codpago' => FormaPago::findWhere([Where::eq('idempresa', $companyId)])->codpago,
            'fecha' => date('Y-m-d'),
            'hora' => date('H:i:s'),
            'observaciones' => $marker,
        ]);

        return [['multireqtoken' => $token, 'data' => $data], 'observaciones'];
    }

    private function encode(array $post, string $action): array
    {
        $post['data']['action'] = $action;

        return ['action' => $action, 'code' => '', 'data' => json_encode($post['data'])] + $post;
    }

    /**
     * Values a browser would submit from the first form with that name or
     * holding a field with that name: inputs, checked boxes, selected options
     * and text areas.
     *
     * @return array<string, string>
     */
    private function formFields(string $html, string $field): array
    {
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        $xpath = new \DOMXPath($document);
        foreach ($xpath->query('//form') as $form) {
            $named = $form->getAttribute('name') === $field;
            if (false === $named && 0 === $xpath->query('.//*[@name="' . $field . '"]', $form)->length) {
                continue;
            }

            $values = [];
            foreach ($xpath->query('.//input[@name]', $form) as $input) {
                $type = strtolower($input->getAttribute('type'));
                if (in_array($type, ['checkbox', 'radio'], true) && !$input->hasAttribute('checked')) {
                    continue;
                }
                $values[$input->getAttribute('name')] = $input->getAttribute('value');
            }
            foreach ($xpath->query('.//select[@name]', $form) as $select) {
                $selected = $xpath->query('.//option[@selected]', $select)->item(0)
                    ?? $xpath->query('.//option', $select)->item(0);
                $values[$select->getAttribute('name')] = null === $selected ? '' : $selected->getAttribute('value');
            }
            foreach ($xpath->query('.//textarea[@name]', $form) as $area) {
                $values[$area->getAttribute('name')] = $area->textContent;
            }

            return $values;
        }

        return [];
    }

    private function uniqueCode(string $class, string $key): string
    {
        do {
            $code = in_array($key, ['codcuenta', 'codejercicio'], true) ?
                (string)random_int(4100, 4999) : 'S' . random_int(100, 999);
        } while (null !== $class::find($code));

        return $code;
    }
}
