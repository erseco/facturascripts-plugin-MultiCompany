<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Dinamic\Model\Contacto;
use FacturaScripts\Plugins\MultiCompany\Lib\ActionPolicy;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\DemoData;
use PHPUnit\Framework\TestCase;

/**
 * The check that stops a global native action before it reaches another
 * company (the HTTP tests cover the refusal end to end).
 */
final class GlobalActionPreflightTest extends TestCase
{
    use DocumentFixtures;
    use HttpTestClient;
    use MultiCompanyFixtures;

    protected function setUp(): void
    {
        $this->setUpFixtures();
        CompanyContext::withoutContext(static function () {
            DemoData::install();
        });
    }

    protected function tearDown(): void
    {
        CompanyContext::withoutContext(function () {
            $this->tearDownFixtures();
        });
        $this->purgeDocuments();
    }

    public function testPendingInvoicesOfAnotherCompany(): void
    {
        [$own, $foreign] = [$this->demoCompanyId('atlantico'), $this->demoCompanyId('norte')];
        $invoice = $this->createDocument('FacturaCliente', $foreign, [100.0], '', false);
        $tab = ['activetab' => 'ListFacturaCliente'];

        self::assertTrue(ActionPolicy::spansOtherCompanies('generate-accounting-entries', $tab, $own));
        // only the invoices of the active tab, only this action
        self::assertFalse(ActionPolicy::spansOtherCompanies('generate-accounting-entries', ['activetab' => 'X'], $own));
        self::assertFalse(ActionPolicy::spansOtherCompanies('export', $tab, $own));

        self::assertTrue($invoice->delete());
        self::assertFalse(ActionPolicy::spansOtherCompanies('generate-accounting-entries', $tab, $own));
    }

    public function testCustomerAddressUsedByAnotherCompany(): void
    {
        [$own, $foreign] = [$this->demoCompanyId('atlantico'), $this->demoCompanyId('norte')];
        $invoice = $this->createDocument('FacturaCliente', $foreign);
        $contact = new Contacto();
        $contact->codcliente = $invoice->codcliente;
        $contact->descripcion = 'MultiCompany preflight test';
        $contact->direccion = 'Preflight street 1';
        self::assertTrue($contact->save());
        $this->cleanup[] = $contact;
        (new DataBase())->exec('UPDATE facturascli SET idcontactofact = ' . (int)$contact->idcontacto
            . ' WHERE idfactura = ' . (int)$invoice->idfactura);

        $data = ['codcliente' => $invoice->codcliente, 'idcontacto' => (string)$contact->idcontacto];
        self::assertTrue(ActionPolicy::spansOtherCompanies('update-docs-address', $data, $own));
        // the company that owns the document is not "another" one
        self::assertFalse(ActionPolicy::spansOtherCompanies('update-docs-address', $data, $foreign));
    }
}
