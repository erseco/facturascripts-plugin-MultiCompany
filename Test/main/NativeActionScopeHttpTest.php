<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\Lib\Calculator;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\AlbaranCliente;
use FacturaScripts\Dinamic\Model\Cliente;
use FacturaScripts\Dinamic\Model\Contacto;
use FacturaScripts\Dinamic\Model\EstadoDocumento;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\Serie;
use FacturaScripts\Plugins\MultiCompany\Lib\ActionPolicy;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\DemoData;
use PHPUnit\Framework\TestCase;

/**
 * Native actions that run their own queries instead of the scoped views:
 * they must never read or change another company's records.
 *
 * Every case uses the demo companies and checks the database, not only the
 * HTTP status.
 */
final class NativeActionScopeHttpTest extends TestCase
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
        $this->purgeDocuments();
        if (is_string($this->cookieJar) && is_file($this->cookieJar)) {
            unlink($this->cookieJar);
        }
    }

    /** Invoice gaps: the native action reads every company's sequences. */
    public function testRestrictedUserCannotListForeignInvoiceGaps(): void
    {
        [$own, $foreign] = [$this->demoCompanyId('atlantico'), $this->demoCompanyId('norte')];
        $ownSerie = $this->createInvoicesWithGap($own);
        $foreignSerie = $this->createInvoicesWithGap($foreign);
        $user = $this->createFullAccessUser([$own]);

        $this->login($user->nick, 'Demo1234!');
        $this->selectCompany($own);
        $form = $this->pageToken('/ListFacturaCliente');
        $response = $this->request('POST', '/ListFacturaCliente', ['action' => 'look-for-gaps'] + $form['fields']);
        self::assertStringNotContainsString($foreignSerie->descripcion, $response['body'], 'foreign gap disclosed');
        self::assertStringNotContainsString($ownSerie->descripcion, $response['body']);
        self::assertSame(403, $response['status']);
        self::assertStringNotContainsString('look-for-gaps', $form['page']['body'], 'the button must be hidden');

        // nor through the page URL behind an allowed posted action
        $form = $this->pageToken('/ListFacturaCliente');
        $url = '/ListFacturaCliente?action=look-for-gaps';
        $response = $this->request('POST', $url, ['action' => 'export'] + $form['fields']);
        self::assertSame(403, $response['status']);
        self::assertStringNotContainsString($foreignSerie->descripcion, $response['body']);
    }

    /** Invoice gaps: administrators keep the native, global action. */
    public function testAdministratorFindsInvoiceGaps(): void
    {
        $own = $this->demoCompanyId('atlantico');
        $ownSerie = $this->createInvoicesWithGap($own);

        $this->login('admin', 'admin');
        $this->selectCompany($own);
        $form = $this->pageToken('/ListFacturaCliente');
        self::assertStringContainsString('look-for-gaps', $form['page']['body']);

        $response = $this->request('POST', '/ListFacturaCliente', ['action' => 'look-for-gaps'] + $form['fields']);
        self::assertSame(200, $response['status']);
        self::assertStringContainsString($ownSerie->descripcion, $response['body']);
    }

    /** Bulk accounting: the native action takes pending invoices of every company. */
    public function testBulkAccountingNeverTouchesAnotherCompany(): void
    {
        [$own, $foreign] = [$this->demoCompanyId('atlantico'), $this->demoCompanyId('norte')];
        $ownInvoice = $this->createDocument('FacturaCliente', $own, [100.0], '', false);
        $foreignInvoice = $this->createDocument('FacturaCliente', $foreign, [200.0], '', false);
        $user = $this->createFullAccessUser([$own]);

        $this->login($user->nick, 'Demo1234!');
        $this->selectCompany($own);
        $form = $this->pageToken('/ListFacturaCliente');
        $response = $this->request('POST', '/ListFacturaCliente', [
            'action' => 'generate-accounting-entries', 'activetab' => 'ListFacturaCliente',
        ] + $form['fields']);
        self::assertEmpty(FacturaCliente::find($foreignInvoice->idfactura)->idasiento, 'foreign entry created');
        self::assertEmpty(FacturaCliente::find($ownInvoice->idfactura)->idasiento);
        self::assertSame(403, $response['status']);
        self::assertStringNotContainsString('generate-accounting-entries', $form['page']['body']);

        // an administrator is told before anything runs that it spans other companies
        $this->login('admin', 'admin');
        $this->selectCompany($own);
        $form = $this->pageToken('/ListFacturaCliente');
        $response = $this->request('POST', '/ListFacturaCliente', [
            'action' => 'generate-accounting-entries', 'activetab' => 'ListFacturaCliente',
        ] + $form['fields']);
        self::assertSame(403, $response['status']);
        self::assertStringContainsString(Tools::trans('multicompany-global-operation'), $response['body']);
        self::assertEmpty(FacturaCliente::find($foreignInvoice->idfactura)->idasiento);
        self::assertEmpty(FacturaCliente::find($ownInvoice->idfactura)->idasiento, 'partly run');

        // the core falls back to the query string for the tab: the check must see it there too
        $form = $this->pageToken('/ListFacturaCliente');
        $response = $this->request('POST', '/ListFacturaCliente?activetab=ListFacturaCliente', [
            'action' => 'generate-accounting-entries',
        ] + $form['fields']);
        self::assertSame(403, $response['status']);
        self::assertStringContainsString(Tools::trans('multicompany-global-operation'), $response['body']);
        self::assertEmpty(FacturaCliente::find($foreignInvoice->idfactura)->idasiento);
        self::assertEmpty(FacturaCliente::find($ownInvoice->idfactura)->idasiento, 'partly run');

        // the check itself: only the invoices of the active tab, only this action
        $tab = ['activetab' => 'ListFacturaCliente'];
        self::assertTrue(ActionPolicy::spansOtherCompanies('generate-accounting-entries', $tab, $own));
        self::assertFalse(ActionPolicy::spansOtherCompanies('generate-accounting-entries', ['activetab' => 'X'], $own));
        self::assertFalse(ActionPolicy::spansOtherCompanies('export', $tab, $own));

        // with nothing pending elsewhere it runs as in the core
        $this->assertTrue(FacturaCliente::find($foreignInvoice->idfactura)->delete());
        self::assertFalse(ActionPolicy::spansOtherCompanies('generate-accounting-entries', $tab, $own));
        $form = $this->pageToken('/ListFacturaCliente');
        $response = $this->request('POST', '/ListFacturaCliente', [
            'action' => 'generate-accounting-entries', 'activetab' => 'ListFacturaCliente',
        ] + $form['fields']);
        self::assertSame(200, $response['status']);
        self::assertNotEmpty(FacturaCliente::find($ownInvoice->idfactura)->idasiento);
    }

    /** Customer address: the native action rewrites documents of every company. */
    public function testDocumentAddressUpdateNeverTouchesAnotherCompany(): void
    {
        [$own, $foreign] = [$this->demoCompanyId('atlantico'), $this->demoCompanyId('norte')];
        $ownInvoice = $this->createDocument('FacturaCliente', $own);
        $foreignInvoice = $this->createDocument('FacturaCliente', $foreign);
        $customer = Cliente::find($ownInvoice->codcliente);
        $address = $customer->getDefaultAddress();
        $data = ['action' => 'update-docs-address', 'activetab' => 'EditDireccionContacto',
            'idcontacto' => (string)$address->idcontacto, 'codcliente' => $customer->codcliente];
        $url = '/EditCliente?code=' . rawurlencode($customer->codcliente);
        $this->setInvoiceAddress([$ownInvoice, $foreignInvoice], 'Old address');
        $user = $this->createFullAccessUser([$own]);

        $this->login($user->nick, 'Demo1234!');
        $this->selectCompany($own);
        $form = $this->pageToken($url);
        $response = $this->request('POST', $url, $data + $form['fields']);
        self::assertSame('Old address', FacturaCliente::find($foreignInvoice->idfactura)->direccion, 'foreign changed');
        self::assertSame(403, $response['status']);
        self::assertStringNotContainsString('update-docs-address', $form['page']['body']);

        // an administrator: the action would update the own invoice and then stop on the
        // other company's one, so it is refused before anything runs
        $contact = new Contacto();
        $contact->codcliente = $customer->codcliente;
        $contact->descripcion = 'MultiCompany test';
        $contact->direccion = 'New street 1';
        self::assertTrue($contact->save());
        $this->setInvoiceContact([$ownInvoice, $foreignInvoice], (int)$contact->idcontacto);
        $data['idcontacto'] = (string)$contact->idcontacto;
        self::assertTrue(ActionPolicy::spansOtherCompanies('update-docs-address', $data, $own));
        $noContact = ['idcontacto' => '0'] + $data;
        self::assertFalse(ActionPolicy::spansOtherCompanies('update-docs-address', $noContact, $own));
        $this->login('admin', 'admin');
        $this->selectCompany($own);
        $form = $this->pageToken($url);
        $response = $this->request('POST', $url, $data + $form['fields']);
        self::assertSame(403, $response['status']);
        self::assertStringContainsString(Tools::trans('multicompany-global-operation'), $response['body']);
        self::assertSame('Old address', FacturaCliente::find($foreignInvoice->idfactura)->direccion);
        self::assertSame('Old address', FacturaCliente::find($ownInvoice->idfactura)->direccion, 'partly run');

        // with that address only used in the active company it runs as in the core
        $this->setInvoiceContact([$foreignInvoice], (int)$address->idcontacto);
        $form = $this->pageToken($url);
        $response = $this->request('POST', $url, $data + $form['fields']);
        self::assertSame(200, $response['status']);
        self::assertSame('New street 1', FacturaCliente::find($ownInvoice->idfactura)->direccion);
        self::assertSame('Old address', FacturaCliente::find($foreignInvoice->idfactura)->direccion);
        self::assertTrue(FacturaCliente::find($ownInvoice->idfactura)->delete());
        self::assertTrue($contact->delete());
    }

    /** Selected rows and invoice ids of another company are refused before the action runs. */
    public function testForeignSelectionsAreRefused(): void
    {
        [$own, $foreign] = [$this->demoCompanyId('atlantico'), $this->demoCompanyId('norte')];
        $ownInvoice = $this->createDocument('FacturaCliente', $own);
        $foreignInvoice = $this->createDocument('FacturaCliente', $foreign);
        $user = $this->createFullAccessUser([$own]);

        $this->login($user->nick, 'Demo1234!');
        $this->selectCompany($own);
        foreach (['pay-invoice', 'lock-invoice'] as $action) {
            $form = $this->pageToken('/ListFacturaCliente');
            $response = $this->request('POST', '/ListFacturaCliente', [
                'action' => $action, 'activetab' => 'ListFacturaCliente', 'codes' => [$foreignInvoice->idfactura],
            ] + $form['fields']);
            self::assertSame(403, $response['status'], $action);
        }
        $stored = FacturaCliente::find($foreignInvoice->idfactura);
        self::assertTrue((bool)$stored->editable);
        self::assertFalse((bool)$stored->pagada);

        $url = '/EditFacturaCliente?code=' . $ownInvoice->idfactura;
        $form = $this->pageToken($url);
        $line = $foreignInvoice->getLines()[0];
        $response = $this->request('POST', $url, [
            'action' => 'new-refund', 'idfactura' => (string)$foreignInvoice->idfactura,
            'refund_' . $line->idlinea => '1', 'fecha' => date('d-m-Y'), 'codserie' => 'R',
        ] + $form['fields']);
        self::assertSame(403, $response['status']);
        self::assertSame(0, FacturaCliente::count([Where::eq('idfacturarect', $foreignInvoice->idfactura)]));

        // the native actions still work on the company's own rows
        $form = $this->pageToken('/ListFacturaCliente');
        $response = $this->request('POST', '/ListFacturaCliente', [
            'action' => 'pay-invoice', 'activetab' => 'ListFacturaCliente', 'codes' => [$ownInvoice->idfactura],
        ] + $form['fields']);
        self::assertNotSame(403, $response['status']);
        self::assertTrue((bool)FacturaCliente::find($ownInvoice->idfactura)->pagada);
    }



    /** Grouping: the native DocumentStitcher joins delivery notes of the company only. */
    public function testDeliveryNotesAreGroupedWithinTheCompany(): void
    {
        [$own, $foreign] = [$this->demoCompanyId('atlantico'), $this->demoCompanyId('norte')];
        $first = $this->createDocument('AlbaranCliente', $own, [100.0]);
        $second = $this->createDocument('AlbaranCliente', $own, [50.0, 25.0]);
        $foreignNote = $this->createDocument('AlbaranCliente', $foreign, [300.0]);
        $user = $this->createFullAccessUser([$own]);
        $this->login($user->nick, 'Demo1234!');
        $this->selectCompany($own);

        $response = $this->request('GET', '/DocumentStitcher?model=AlbaranCliente&codes='
            . $first->idalbaran . ',' . $foreignNote->idalbaran);
        self::assertSame(403, $response['status'], 'a foreign document must not be loaded');

        $url = '/DocumentStitcher?model=AlbaranCliente&codes=' . $first->idalbaran . ',' . $second->idalbaran;
        $form = $this->pageToken($url);
        self::assertSame(200, $form['page']['status']);
        self::assertStringNotContainsString((string)$foreignNote->codigo, $form['page']['body']);
        $status = EstadoDocumento::findWhere([
            Where::eq('tipodoc', 'AlbaranCliente'), Where::eq('generadoc', 'FacturaCliente'),
        ]);
        $quantities = [];
        foreach (array_merge($first->getLines(), $second->getLines()) as $line) {
            $quantities['approve_quant_' . $line->idlinea] = '1';
        }
        $this->request('POST', $url, ['status' => (string)$status->idestado] + $quantities + $form['fields']);

        $invoice = FacturaCliente::findWhere([Where::eq('codcliente', $first->codcliente),
            Where::eq('idempresa', $own), Where::eq('neto', 175.0)], ['idfactura' => 'DESC']);
        self::assertNotNull($invoice, 'the grouped invoice must be created');
        self::assertSame($own, (int)$invoice->idempresa);
        self::assertEqualsWithDelta($first->neto + $second->neto, $invoice->neto, 0.01);
        $lines = $invoice->getLines();
        self::assertEqualsWithDelta(Calculator::getSubtotals($invoice, $lines)['total'], $invoice->total, 0.01);
        self::assertFalse((bool)AlbaranCliente::find($first->idalbaran)->editable);
        self::assertTrue((bool)AlbaranCliente::find($foreignNote->idalbaran)->editable);
    }

    /** Two invoices of a new series numbered 1 and 3: the number 2 is a gap. */
    private function createInvoicesWithGap(int $companyId): Serie
    {
        $serie = new Serie();
        do {
            $serie->codserie = 'G' . random_int(100, 999);
        } while (Serie::find($serie->codserie));
        $serie->descripcion = 'MC gap ' . $serie->codserie . ' ' . $companyId;
        self::assertTrue($serie->save());
        $this->series[] = $serie->codserie;

        $this->createDocument('FacturaCliente', $companyId, [100.0], $serie->codserie);
        $last = $this->createDocument('FacturaCliente', $companyId, [100.0], $serie->codserie);
        $dataBase = new DataBase();
        $dataBase->exec("UPDATE facturascli SET numero = '3' WHERE idfactura = " . (int)$last->idfactura);

        return $serie;
    }

    /** @param FacturaCliente[] $invoices */
    private function setInvoiceContact(array $invoices, int $contactId): void
    {
        $dataBase = new DataBase();
        foreach ($invoices as $invoice) {
            $dataBase->exec('UPDATE facturascli SET idcontactofact = ' . $contactId
                . ' WHERE idfactura = ' . (int)$invoice->idfactura);
        }
    }

    private function setInvoiceAddress(array $invoices, string $address): void
    {
        $dataBase = new DataBase();
        foreach ($invoices as $invoice) {
            $dataBase->exec('UPDATE facturascli SET direccion = ' . $dataBase->var2str($address)
                . ' WHERE idfactura = ' . (int)$invoice->idfactura);
        }
    }
}
