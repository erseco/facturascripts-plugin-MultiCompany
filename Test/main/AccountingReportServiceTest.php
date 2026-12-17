<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\KernelException;
use FacturaScripts\Core\Lib\Accounting\AccountingPlanImport;
use FacturaScripts\Core\Lib\Accounting\ClosingToAcounting;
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
        // every test imports two charts of accounts: do not compare each query with the previous tests' log
        \FacturaScripts\Core\Base\MiniLog::clear();
        $this->setUpFixtures();
        $this->companyA = $this->createCompany('MRA');
        $this->companyB = $this->createCompany('MRB');
        $this->exerciseA = $this->createExercise($this->companyA);
        $this->exerciseB = $this->createExercise($this->companyB);
    }

    protected function tearDown(): void
    {
        // issued invoices cannot be deleted through their model: purge every
        // fiscal year of both companies first, so the companies can be deleted
        $dataBase = new DataBase();
        foreach ([$this->companyA, $this->companyB] as $company) {
            $id = (int)$company->idempresa;
            foreach (['facturascli', 'asientos', 'ejercicios'] as $table) {
                $dataBase->exec('DELETE FROM ' . $table . ' WHERE idempresa = ' . $id);
            }
        }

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

    /**
     * Issue #1, finding 3: the per-rate breakdown must match the native calculator.
     *
     * @dataProvider taxBreakdownCases
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('taxBreakdownCases')]
    public function testTaxBreakdownMatchesNativeTotals(
        array $lines,
        float $discount,
        float $base,
        float $tax,
        float $surcharge
    ): void {
        $invoice = $this->createInvoice(true, $lines, $discount);
        $this->assertAmount($base, (float)$invoice->neto);
        $this->assertAmount($tax, (float)$invoice->totaliva);
        $this->assertAmount($surcharge, (float)$invoice->totalrecargo);

        $sales = AccountingReportService::taxSummary(
            (int)$this->companyA->idempresa,
            $this->exerciseA->codejercicio,
            '2026-01-01',
            '2026-12-31'
        )['sales'];

        $this->assertAmount($base, $sales['base']);
        $this->assertAmount($tax, $sales['tax']);
        $this->assertAmount($surcharge, $sales['surcharge']);
        $this->assertAmount($base, array_sum(array_column($sales['rates'], 'base')));
        $this->assertAmount($tax, array_sum(array_column($sales['rates'], 'tax')));
        $this->assertAmount($surcharge, array_sum(array_column($sales['rates'], 'surcharge')));
        self::assertTrue($sales['breakdown_complete']);
    }

    public static function taxBreakdownCases(): array
    {
        return [
            'global discount' => [[[100, 21, 0, false]], 10.0, 90.0, 18.9, 0.0],
            'suplido' => [[[100, 21, 0, false], [50, 0, 0, true]], 0.0, 100.0, 21.0, 0.0],
            'surcharge' => [[[100, 21, 5.2, false]], 0.0, 100.0, 21.0, 5.2],
            'several rates' => [[[100, 21, 0, false], [200, 10, 0, false], [50, 0, 0, false]], 0.0, 350.0, 41.0, 0.0],
            'igic rates' => [[[100, 7, 0, false], [100, 3, 0, false]], 0.0, 200.0, 10.0, 0.0],
            'credit note' => [[[-100, 21, 0, false]], 0.0, -100.0, -21.0, 0.0],
            'line and global discount' => [[[100, 21, 0, false], [100, 10, 0, false]], 5.0, 190.0, 29.45, 0.0],
        ];
    }

    /** Issue #1, finding 4: closing a fiscal year must not erase the trial balance. */
    public function testTrialBalanceExcludesClosingEntriesByDefault(): void
    {
        [$bank, $capital, , $sales, , $expense] = array_values($this->subaccounts($this->exerciseA));
        $opening = [[$bank, 1000, 0], [$capital, 0, 1000]];
        $this->createEntry($this->companyA, $this->exerciseA, '2026-01-01', $opening, 'A');
        $this->createEntry($this->companyA, $this->exerciseA, '2026-03-01', [[$bank, 300, 0], [$sales, 0, 300]]);
        $this->createEntry($this->companyA, $this->exerciseA, '2026-04-01', [[$expense, 100, 0], [$bank, 0, 100]]);
        // regularization: results to 129, then closing of every balance account
        $this->createEntry($this->companyA, $this->exerciseA, '2026-12-31', [
            [$sales, 300, 0], [$expense, 0, 100], [$capital, 0, 200],
        ], 'R');
        $this->createEntry($this->companyA, $this->exerciseA, '2026-12-31', [
            [$capital, 1200, 0], [$bank, 0, 1200],
        ], 'C');

        $before = array_column(
            AccountingReportService::rows($this->exerciseA->codejercicio, '2026-01-01', '2026-12-31'),
            null,
            'code'
        );
        $this->assertAmount(1200.0, $before[$bank->codsubcuenta]['closing']);
        $this->assertAmount(-300.0, $before[$sales->codsubcuenta]['closing']);
        $this->assertAmount(100.0, $before[$expense->codsubcuenta]['closing']);
        $this->assertAmount(-1000.0, $before[$capital->codsubcuenta]['closing']);

        $after = array_column(
            AccountingReportService::rows($this->exerciseA->codejercicio, '2026-01-01', '2026-12-31', true),
            null,
            'code'
        );
        foreach ([$bank, $sales, $expense, $capital] as $subaccount) {
            $this->assertAmount(0.0, $after[$subaccount->codsubcuenta]['closing']);
        }
    }

    /** The native year-end closing runs inside the active company and leaves the others untouched. */
    public function testNativeClosingStaysInTheCompany(): void
    {
        [$bank, $capital, , $sales, , $expense] = array_values($this->subaccounts($this->exerciseA));
        $this->createEntry($this->companyA, $this->exerciseA, '2026-01-01', [[$bank, 1000, 0], [$capital, 0, 1000]]);
        $this->createEntry($this->companyA, $this->exerciseA, '2026-03-01', [[$bank, 300, 0], [$sales, 0, 300]]);
        $this->createEntry($this->companyA, $this->exerciseA, '2026-04-01', [[$expense, 100, 0], [$bank, 0, 100]]);

        $subaccountsB = $this->subaccounts($this->exerciseB);
        $this->createEntry($this->companyB, $this->exerciseB, '2026-02-10', [
            [$subaccountsB[0], 50, 0], [$subaccountsB[1], 0, 50],
        ]);
        $entriesB = Asiento::count([Where::eq('codejercicio', $this->exerciseB->codejercicio)]);

        $admin = $this->createAdminUser();
        $this->useCompanyContext((int)$this->companyA->idempresa, $admin->nick, true);
        $closing = new ClosingToAcounting();
        self::assertTrue($closing->exec($this->exerciseA, ['copySubAccounts' => true]));

        $exercise = Ejercicio::find($this->exerciseA->codejercicio);
        self::assertSame(Ejercicio::EXERCISE_STATUS_CLOSED, $exercise->estado);
        $generated = Asiento::all([
            Where::eq('codejercicio', $this->exerciseA->codejercicio),
            Where::in('operacion', [Asiento::OPERATION_REGULARIZATION, Asiento::OPERATION_CLOSING]),
        ]);
        self::assertCount(2, $generated);
        foreach ($generated as $entry) {
            self::assertSame((int)$this->companyA->idempresa, (int)$entry->idempresa);
        }

        // the opening entry goes to the next fiscal year of the same company
        $opening = Asiento::findWhere([
            Where::eq('operacion', Asiento::OPERATION_OPENING),
            Where::eq('idempresa', $this->companyA->idempresa),
        ]);
        self::assertNotNull($opening);
        $next = Ejercicio::find($opening->codejercicio);
        self::assertSame((int)$this->companyA->idempresa, (int)$next->idempresa);
        $this->cleanup[] = $next;

        // the other company keeps its open fiscal year and its entries
        self::assertSame(Ejercicio::EXERCISE_STATUS_OPEN, Ejercicio::find($this->exerciseB->codejercicio)->estado);
        self::assertSame($entriesB, Asiento::count([Where::eq('codejercicio', $this->exerciseB->codejercicio)]));

        // and the default trial balance still shows the balances before the closing
        $rows = array_column(
            AccountingReportService::rows($this->exerciseA->codejercicio, '2026-01-01', '2026-12-31'),
            null,
            'code'
        );
        $this->assertAmount(1200.0, $rows[$bank->codsubcuenta]['closing']);

        // reopening it with the native service removes the generated entries
        self::assertTrue($closing->delete($exercise, ['deleteClosing' => true]));
        self::assertSame(0, Asiento::count([
            Where::eq('codejercicio', $this->exerciseA->codejercicio),
            Where::in('operacion', [Asiento::OPERATION_REGULARIZATION, Asiento::OPERATION_CLOSING]),
        ]));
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

    private function createEntry(
        Empresa $company,
        Ejercicio $exercise,
        string $date,
        array $lines,
        ?string $operation = null
    ): Asiento {
        $entry = new Asiento();
        $entry->operacion = $operation;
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
        do {
            $exercise->codejercicio = 'R' . random_int(100, 999);
        } while (Ejercicio::find($exercise->codejercicio));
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

    private function createInvoice(
        bool $issued,
        array $lines = [[100, 21, 0, false]],
        float $discount = 0.0
    ): FacturaCliente {
        $customer = $this->demoCustomer();
        $product = $this->demoProduct();
        $warehouse = Almacen::findWhere([Where::eq('idempresa', $this->companyA->idempresa)]);
        if (null === $warehouse) {
            $warehouse = new Almacen();
            $warehouse->codalmacen = $this->freeCode(Almacen::class, 'R', 3);
            $warehouse->nombre = 'Report warehouse';
            $warehouse->idempresa = $this->companyA->idempresa;
            self::assertTrue($warehouse->save());
            $this->cleanup[] = $warehouse;
        }

        $payment = FormaPago::findWhere([Where::eq('idempresa', $this->companyA->idempresa)]);
        if (null === $payment) {
            $payment = new FormaPago();
            $payment->codpago = $this->freeCode(FormaPago::class, 'R', 3);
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

        $invoice->dtopor1 = $discount;
        foreach ($lines as [$price, $vat, $surcharge, $suplido]) {
            $line = $invoice->getNewLine();
            $line->referencia = $product->referencia;
            $line->descripcion = 'Report fixture line';
            $line->cantidad = $price < 0 ? -1 : 1;
            $line->pvpunitario = abs($price);
            $line->iva = $vat;
            $line->recargo = $surcharge;
            $line->suplido = $suplido;
            self::assertTrue($line->save());
        }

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
