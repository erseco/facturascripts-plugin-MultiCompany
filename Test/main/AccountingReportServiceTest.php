<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\KernelException;
use FacturaScripts\Core\Lib\Accounting\AccountingPlanImport;
use FacturaScripts\Core\Lib\Calculator;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\Asiento;
use FacturaScripts\Dinamic\Model\Cliente;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\EstadoDocumento;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\FormaPago;
use FacturaScripts\Dinamic\Model\Partida;
use FacturaScripts\Dinamic\Model\Producto;
use FacturaScripts\Dinamic\Model\Serie;
use FacturaScripts\Dinamic\Model\Subcuenta;
use FacturaScripts\Plugins\MultiCompany\Lib\AccountingReportService;
use PHPUnit\Framework\TestCase;

final class AccountingReportServiceTest extends TestCase
{
    use MultiCompanyFixtures;

    /** @var Empresa */
    private $companyA;

    /** @var Empresa */
    private $companyB;

    /** @var Ejercicio */
    private $exerciseA;

    /** @var Ejercicio */
    private $exerciseB;

    protected function setUp(): void
    {
        $this->setUpFixtures();
        $this->companyA = $this->createCompany('MRA');
        $this->companyB = $this->createCompany('MRB');
        $this->exerciseA = $this->createExercise($this->companyA);
        $this->exerciseB = $this->createExercise($this->companyB);
    }

    protected function tearDown(): void
    {
        $this->tearDownFixtures();
    }

    public function testTrialBalanceOpeningPeriodAndClosing(): void
    {
        $subaccountsA = $this->subaccounts($this->exerciseA);
        [$bank, $capital, $customer, $sales, $vat, $expense] = array_values($subaccountsA);

        $this->createEntry($this->companyA, $this->exerciseA, '2026-01-10', [
            [$bank, 1000, 0],
            [$capital, 0, 1000],
        ]);
        $this->createEntry($this->companyA, $this->exerciseA, '2026-02-10', [
            [$customer, 121, 0],
            [$sales, 0, 100],
            [$vat, 0, 21],
        ]);
        $this->createEntry($this->companyA, $this->exerciseA, '2026-02-15', [
            [$expense, 30, 0],
            [$bank, 0, 30],
        ]);

        $subaccountsB = $this->subaccounts($this->exerciseB);
        $this->createEntry($this->companyB, $this->exerciseB, '2026-02-10', [
            [$subaccountsB[0], 999999.99, 0],
            [$subaccountsB[1], 0, 999999.99],
        ]);

        $rows = AccountingReportService::rows($this->exerciseA->codejercicio, '2026-02-01', '2026-02-28');
        $byCode = array_column($rows, null, 'code');

        $this->assertAmount(1000.0, $byCode[$bank->codsubcuenta]['opening']);
        $this->assertAmount(-30.0, $byCode[$bank->codsubcuenta]['debit'] - $byCode[$bank->codsubcuenta]['credit']);
        $this->assertAmount(970.0, $byCode[$bank->codsubcuenta]['closing']);

        $this->assertAmount(-1000.0, $byCode[$capital->codsubcuenta]['opening']);
        $this->assertAmount(-1000.0, $byCode[$capital->codsubcuenta]['closing']);

        $this->assertAmount(121.0, $byCode[$customer->codsubcuenta]['debit']);
        $this->assertAmount(121.0, $byCode[$customer->codsubcuenta]['closing']);

        $this->assertAmount(100.0, $byCode[$sales->codsubcuenta]['credit']);
        $this->assertAmount(-100.0, $byCode[$sales->codsubcuenta]['closing']);

        $this->assertAmount(21.0, $byCode[$vat->codsubcuenta]['credit']);
        $this->assertAmount(-21.0, $byCode[$vat->codsubcuenta]['closing']);

        $this->assertAmount(30.0, $byCode[$expense->codsubcuenta]['debit']);
        $this->assertAmount(30.0, $byCode[$expense->codsubcuenta]['closing']);

        $totals = AccountingReportService::totals($rows);
        $this->assertAmount(151.0, $totals['debit']);
        $this->assertAmount(151.0, $totals['credit']);
        $this->assertAmount(0.0, $totals['closing']);

        foreach ($rows as $row) {
            foreach (['opening', 'debit', 'credit', 'closing'] as $field) {
                self::assertNotEquals(999999.99, $row[$field], 'another company leaked into the report');
            }
        }
    }

    public function testTaxSummaryExcludesDraftsAndUsesIssuedTotals(): void
    {
        $issued = $this->createInvoice(true);
        $this->createInvoice(false);

        $summary = AccountingReportService::taxSummary(
            (int)$this->companyA->idempresa,
            $this->exerciseA->codejercicio,
            '2026-02-01',
            '2026-02-28'
        );

        self::assertSame(1, $summary['sales']['count'], 'draft invoices must be excluded');
        $this->assertAmount((float)$issued->neto, $summary['sales']['base']);
        $this->assertAmount((float)$issued->totaliva, $summary['sales']['tax']);
        $this->assertAmount((float)$issued->totaliva, $summary['difference']);
    }

    public function testExerciseMustBelongToTheCompany(): void
    {
        $this->expectException(KernelException::class);
        AccountingReportService::selectedExercise(
            $this->exerciseB->codejercicio,
            (int)$this->companyA->idempresa
        );
    }

    private function assertAmount(float $expected, float $actual): void
    {
        self::assertEqualsWithDelta($expected, $actual, 0.001);
    }

    private function createEntry(Empresa $company, Ejercicio $exercise, string $date, array $lines): Asiento
    {
        $entry = new Asiento();
        $entry->codejercicio = $exercise->codejercicio;
        $entry->idempresa = $company->idempresa;
        $entry->fecha = $date;
        $entry->concepto = 'Deterministic fixture ' . $date;
        $entry->numero = '1';
        $entry->importe = array_sum(array_column($lines, 1));
        self::assertTrue($entry->save());
        $this->cleanup[] = $entry;

        foreach ($lines as [$subaccount, $debit, $credit]) {
            $line = new Partida();
            $line->idasiento = $entry->idasiento;
            $line->codsubcuenta = $subaccount->codsubcuenta;
            $line->concepto = 'Fixture line';
            $line->debe = $debit;
            $line->haber = $credit;
            self::assertTrue($line->save());
        }

        return $entry;
    }

    private function createExercise(Empresa $company): Ejercicio
    {
        $exercise = new Ejercicio();
        $exercise->codejercicio = 'R' . random_int(100, 999);
        $exercise->nombre = 'Report exercise ' . $company->idempresa;
        $exercise->idempresa = $company->idempresa;
        $exercise->fechainicio = '2026-01-01';
        $exercise->fechafin = '2026-12-31';
        $exercise->longsubcuenta = 10;
        self::assertTrue($exercise->save());
        $this->cleanup[] = $exercise;

        $plan = FS_FOLDER . '/Core/Data/Codpais/ESP/defaultPlan.csv';
        (new AccountingPlanImport())->importCSV($plan, $exercise->codejercicio);

        return $exercise;
    }

    private function createInvoice(bool $issued): FacturaCliente
    {
        $customer = $this->demoCustomer();
        $product = $this->demoProduct();
        $warehouse = Almacen::findWhere([Where::eq('idempresa', $this->companyA->idempresa)]);
        if (null === $warehouse) {
            $warehouse = new Almacen();
            $warehouse->codalmacen = 'R' . random_int(100, 999);
            $warehouse->nombre = 'Report warehouse';
            $warehouse->idempresa = $this->companyA->idempresa;
            self::assertTrue($warehouse->save());
            $this->cleanup[] = $warehouse;
        }

        $payment = FormaPago::findWhere([Where::eq('idempresa', $this->companyA->idempresa)]);
        if (null === $payment) {
            $payment = new FormaPago();
            $payment->codpago = 'R' . random_int(100, 999);
            $payment->descripcion = 'Report payment';
            $payment->idempresa = $this->companyA->idempresa;
            self::assertTrue($payment->save());
            $this->cleanup[] = $payment;
        }

        $serie = Serie::all([], ['codserie' => 'ASC'], 0, 1)[0];
        $invoice = new FacturaCliente();
        $invoice->setSubject($customer);
        $invoice->codejercicio = $this->exerciseA->codejercicio;
        $invoice->idempresa = $this->companyA->idempresa;
        $invoice->codalmacen = $warehouse->codalmacen;
        $invoice->codserie = $serie->codserie;
        $invoice->codpago = $payment->codpago;
        $invoice->fecha = '2026-02-12';
        $invoice->hora = '10:00:00';
        $invoice->numero = FacturaCliente::count([Where::eq('codejercicio', $this->exerciseA->codejercicio)]) + 1;
        self::assertTrue($invoice->save());
        $this->cleanup[] = $invoice;

        $line = $invoice->getNewLine();
        $line->referencia = $product->referencia;
        $line->descripcion = 'Report fixture line';
        $line->cantidad = 1;
        $line->pvpunitario = 100;
        self::assertTrue($line->save());

        $lines = $invoice->getLines();
        self::assertTrue(Calculator::calculate($invoice, $lines, true));

        $status = EstadoDocumento::findWhere([
            Where::eq('editable', false === $issued),
            Where::eq('tipodoc', 'FacturaCliente'),
        ]) ?? EstadoDocumento::findWhere([Where::eq('editable', false === $issued)]);
        self::assertNotNull($status);
        $invoice->idestado = $status->idestado;
        $invoice->editable = false === $issued;
        self::assertTrue($invoice->save());

        return $invoice;
    }

    private function demoCustomer(): Cliente
    {
        $customer = new Cliente();
        $customer->nombre = 'Report Customer ' . random_int(1000, 9999);
        $customer->razonsocial = $customer->nombre . ', S.L.';
        $customer->cifnif = 'B' . random_int(10000000, 99999999);
        $customer->tipoidfiscal = 'CIF';
        $customer->regimeniva = 'General';
        $customer->codpais = 'ESP';
        self::assertTrue($customer->save());
        $this->cleanup[] = $customer;

        return $customer;
    }

    private function demoProduct(): Producto
    {
        $product = new Producto();
        $product->referencia = 'REP-' . random_int(100000, 999999);
        $product->descripcion = 'Report product';
        $product->precio = 100;
        $product->nostock = true;
        self::assertTrue($product->save());
        $this->cleanup[] = $product;

        return $product;
    }

    /** @return Subcuenta[] */
    private function subaccounts(Ejercicio $exercise): array
    {
        $prefixes = ['572', '100', '430', '700', '477', '6'];
        $result = [];
        foreach ($prefixes as $prefix) {
            $subaccount = Subcuenta::findWhere([
                Where::eq('codejercicio', $exercise->codejercicio),
                Where::like('codsubcuenta', $prefix . '%'),
            ]);
            if (null === $subaccount) {
                $subaccount = Subcuenta::findWhere([Where::eq('codejercicio', $exercise->codejercicio)]);
            }
            self::assertNotNull($subaccount);
            $result[] = $subaccount;
        }

        return $result;
    }
}
