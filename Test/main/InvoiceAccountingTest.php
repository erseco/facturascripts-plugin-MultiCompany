<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\KernelException;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Asiento;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\MultiCompanyDemoRecord;
use FacturaScripts\Dinamic\Model\Partida;
use FacturaScripts\Dinamic\Model\ReciboCliente;
use FacturaScripts\Dinamic\Model\RegularizacionImpuesto;
use FacturaScripts\Dinamic\Model\Subcuenta;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyWritePolicy;
use FacturaScripts\Plugins\MultiCompany\Lib\DemoData;
use PHPUnit\Framework\TestCase;

final class InvoiceAccountingTest extends TestCase
{
    use MultiCompanyFixtures;

    protected function tearDown(): void
    {
        $this->tearDownFixtures();
    }

    public function testNativeInvoiceAndEntryRelationships(): void
    {
        $this->setUpFixtures();
        DemoData::install();
        $invoice = FacturaCliente::find(MultiCompanyDemoRecord::findRecord('invoice', 'atlantico')->idrecord);
        $other = FacturaCliente::find(MultiCompanyDemoRecord::findRecord('invoice', 'teide')->idrecord);
        $this->useCompanyContext($invoice->idempresa, 'tester');
        $entry = Asiento::find($invoice->idasiento);
        self::assertTrue(CompanyWritePolicy::check($entry));
        self::assertTrue(CompanyWritePolicy::check($invoice));
        $invoice->idasiento = null;
        self::assertTrue(CompanyWritePolicy::check($invoice));
        $invoice->idasiento = $other->idasiento;
        $this->reject($invoice);
        $invoice->idasiento = $entry->idasiento;
        $invoice->codpago = $other->codpago;
        $this->reject($invoice);
        $invoice->codpago = null;
        $this->reject($invoice);

        $receipt = ReciboCliente::findWhere([Where::eq('idfactura', $invoice->idfactura)]);
        self::assertTrue(CompanyWritePolicy::check($receipt));
        $receipt->idfactura = $other->idfactura;
        $this->reject($receipt);
        $receipt->idfactura = -1;
        $this->reject($receipt);

        $line = Partida::findWhere([Where::eq('idasiento', $entry->idasiento)]);
        $foreign = Partida::findWhere([Where::eq('idasiento', $other->idasiento)]);
        self::assertTrue(CompanyWritePolicy::check($line));
        $account = Subcuenta::find($line->idsubcuenta);
        self::assertTrue(CompanyWritePolicy::check($account));
        $line->idcontrapartida = $foreign->idsubcuenta;
        $line->codcontrapartida = $foreign->codsubcuenta;
        $this->reject($line);
        $line->idsubcuenta = $foreign->idsubcuenta;
        $this->reject($line);
        $line->codsubcuenta = null;
        $this->reject($line);

        $settlement = new RegularizacionImpuesto();
        $settlement->idempresa = $invoice->idempresa;
        $settlement->codejercicio = $invoice->codejercicio;
        $settlement->idsubcuentaacr = $account->idsubcuenta;
        $settlement->codsubcuentaacr = $account->codsubcuenta;
        self::assertTrue(CompanyWritePolicy::check($settlement));
        $settlement->idsubcuentadeu = $foreign->idsubcuenta;
        $settlement->codsubcuentadeu = $foreign->codsubcuenta;
        $this->reject($settlement);
    }

    private function reject($model): void
    {
        try {
            CompanyWritePolicy::check($model);
            self::fail('Invalid accounting reference was accepted');
        } catch (KernelException $error) {
            self::assertNotEmpty($error->getMessage());
        }
    }
}
