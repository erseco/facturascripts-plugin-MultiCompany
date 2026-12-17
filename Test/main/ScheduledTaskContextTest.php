<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\Cliente;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyGate;
use FacturaScripts\Plugins\MultiCompany\Lib\DemoData;
use PHPUnit\Framework\TestCase;

/**
 * Scheduled tasks run without a browser session. Natively a document takes
 * its company from its warehouse and its fiscal year and numbering from that
 * company; CompanyContext::runFor() adds the guards of the web for a task
 * that wants them. Neither may take the company of an unrelated session.
 */
final class ScheduledTaskContextTest extends TestCase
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

    /** Without any context, the warehouse decides: company, fiscal year and numbering follow it. */
    public function testNativeTasksFollowTheDocumentsWarehouse(): void
    {
        $first = $this->createInvoiceIn($this->demoCompanyId('atlantico'));
        $second = $this->createInvoiceIn($this->demoCompanyId('norte'));

        foreach ([[$first, 'atlantico'], [$second, 'norte']] as [$invoice, $key]) {
            $company = $this->demoCompanyId($key);
            self::assertSame($company, (int)$invoice->idempresa);
            self::assertSame($company, (int)Almacen::find($invoice->codalmacen)->idempresa);
            self::assertSame($company, (int)Ejercicio::find($invoice->codejercicio)->idempresa);
        }
        self::assertNotSame($first->codejercicio, $second->codejercicio);
        self::assertNull(CompanyContext::companyId());
    }

    public function testTasksRunForAnExplicitCompanyOneAfterAnother(): void
    {
        $companies = [$this->demoCompanyId('atlantico'), $this->demoCompanyId('norte')];
        foreach ($companies as $companyId) {
            $invoice = CompanyContext::runFor($companyId, function () use ($companyId) {
                self::assertSame($companyId, CompanyContext::companyId());
                // a new record takes the task's company defaults, not the default company's
                $invoice = new FacturaCliente();
                self::assertSame($companyId, (int)$invoice->idempresa);
                return $this->createInvoiceIn($companyId);
            });
            self::assertSame($companyId, (int)$invoice->idempresa);
            self::assertSame($companyId, (int)Ejercicio::find($invoice->codejercicio)->idempresa);
            self::assertNull(CompanyContext::companyId(), 'the task context must not outlive the task');
        }
    }

    public function testTaskContextIsRestoredAfterFailuresAndNesting(): void
    {
        [$first, $second] = [$this->demoCompanyId('atlantico'), $this->demoCompanyId('norte')];
        try {
            CompanyContext::runFor($first, static function () {
                throw new \RuntimeException('task failed');
            });
            self::fail('the exception must reach the caller');
        } catch (\RuntimeException $exception) {
            self::assertSame('task failed', $exception->getMessage());
        }
        self::assertNull(CompanyContext::companyId());

        CompanyContext::runFor($first, function () use ($first, $second) {
            CompanyContext::runFor($second, function () use ($second) {
                self::assertSame($second, CompanyContext::companyId());
            });
            self::assertSame($first, CompanyContext::companyId());
            CompanyContext::withoutContext(function () {
                self::assertNull(CompanyContext::companyId());
            });
            self::assertSame($first, CompanyContext::companyId());
        });

        // a browser context comes back unchanged
        $this->useCompanyContext($second, 'tester');
        CompanyContext::runFor($first, static function () {
        });
        self::assertSame($second, CompanyContext::companyId());
    }

    public function testTaskCannotWriteAnotherCompanysRecords(): void
    {
        [$first, $second] = [$this->demoCompanyId('atlantico'), $this->demoCompanyId('norte')];
        $foreign = CompanyContext::withoutContext(function () use ($second) {
            return $this->createInvoiceIn($second);
        });

        CompanyContext::runFor($first, function () use ($foreign) {
            $foreign->observaciones = 'changed by a task of another company';
            try {
                self::assertFalse($foreign->save());
            } catch (\FacturaScripts\Core\KernelException $exception) {
                // the guard refuses the write as it does in the web
            }
        });
        $stored = FacturaCliente::find($foreign->idfactura);
        self::assertNotSame('changed by a task of another company', $stored->observaciones);
    }

    public function testUnknownCompanyIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        CompanyContext::runFor(PHP_INT_MAX, static function () {
            self::fail('the task must not run');
        });
    }

    /** The web cron, called from a browser with a selected company, runs without it. */
    public function testCronDoesNotInheritTheBrowserCompany(): void
    {
        foreach (['/cron', '/Cron', '/cron?job=all'] as $uri) {
            $this->useCompanyContext($this->demoCompanyId('atlantico'), 'tester', true);
            self::assertNotNull(CompanyContext::companyId());
            self::assertTrue(CompanyGate::detachUnattended($uri));
            self::assertNull(CompanyContext::companyId(), $uri);
            self::assertFalse(CompanyContext::isAuthenticated(), $uri);
        }
        $this->useCompanyContext($this->demoCompanyId('atlantico'), 'tester', true);
        self::assertFalse(CompanyGate::detachUnattended('/ListFacturaCliente'));
        self::assertFalse(CompanyGate::detachUnattended('/Cronometro'));
        self::assertNotNull(CompanyContext::companyId());
    }

    private function createInvoiceIn(int $companyId): FacturaCliente
    {
        $invoice = new FacturaCliente();
        $invoice->setSubject(Cliente::find($this->demoRecordId('customer', 'demo')));
        $warehouse = Almacen::findWhere([Where::eq('idempresa', $companyId)]);
        self::assertTrue($invoice->setWarehouse($warehouse->codalmacen));
        self::assertTrue($invoice->setDate(date('d-m-Y'), date('H:i:s')));
        self::assertTrue($invoice->save());
        $line = $invoice->getNewLine(['cantidad' => 1, 'descripcion' => self::$marker, 'pvpunitario' => 10]);
        self::assertTrue($line->save());

        return $invoice;
    }
}
