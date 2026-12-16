<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\Lib\Accounting\ClosingToAcounting;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Asiento;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\Partida;
use FacturaScripts\Dinamic\Model\Subcuenta;
use FacturaScripts\Plugins\MultiCompany\Lib\AccountingReportService;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\DemoData;
use PHPUnit\Framework\TestCase;

/**
 * Closing and reopening a fiscal year from the fiscal year page, as an
 * accountant: the native ClosingToAcounting service runs in the selected
 * company and the other company keeps its year, entries and balances.
 */
final class FiscalYearCloseHttpTest extends TestCase
{
    use DocumentFixtures;
    use HttpTestClient;
    use MultiCompanyFixtures;

    private const GENERATED = [
        Asiento::OPERATION_REGULARIZATION, Asiento::OPERATION_CLOSING, Asiento::OPERATION_OPENING,
    ];

    /** @var int[] */
    private $entries = [];

    /** @var string|null fiscal year the closing created */
    private $newExercise;

    /** @var Ejercicio|null the year this test closes */
    private $year;

    /** @var array<string, array> invoice table => editable invoices before the closing */
    private $editable = [];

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
        // a failed run must not leave the demo year closed
        $year = null === $this->year ? null : Ejercicio::find($this->year->codejercicio);
        if (null !== $year && Ejercicio::EXERCISE_STATUS_CLOSED === $year->estado) {
            CompanyContext::withoutContext(static function () use ($year) {
                (new ClosingToAcounting())->delete($year, ['deleteClosing' => true, 'deleteOpening' => true]);
            });
        }
        // the closing locks the year's invoices and reopening does not unlock them
        foreach ($this->editable as $table => $rows) {
            foreach ($rows as $row) {
                $dataBase->exec('UPDATE ' . $table . ' SET editable = ' . $dataBase->var2str(true)
                    . ', idestado = ' . (int)$row['idestado'] . ' WHERE idfactura = ' . (int)$row['idfactura']);
            }
        }
        foreach ($this->entries as $id) {
            $dataBase->exec('DELETE FROM partidas WHERE idasiento = ' . $id);
            $dataBase->exec('DELETE FROM asientos WHERE idasiento = ' . $id);
        }
        if (null !== $this->newExercise) {
            $where = ' WHERE codejercicio = ' . $dataBase->var2str($this->newExercise);
            $dataBase->exec('DELETE FROM partidas WHERE idasiento IN (SELECT idasiento FROM asientos' . $where . ')');
            foreach (['asientos', 'subcuentas', 'cuentas', 'ejercicios'] as $table) {
                $dataBase->exec('DELETE FROM ' . $table . $where);
            }
        }
        CompanyContext::withoutContext(function () {
            $this->tearDownFixtures();
        });
        $this->purgeDocuments();
        if (is_string($this->cookieJar) && is_file($this->cookieJar)) {
            unlink($this->cookieJar);
        }
    }

    public function testAccountantClosesAndReopensOnlyTheSelectedCompanyYear(): void
    {
        [$own, $other] = [$this->demoCompanyId('atlantico'), $this->demoCompanyId('norte')];
        $yearA = $this->year = $this->currentExercise($own);
        $yearB = $this->currentExercise($other);
        $nextStart = date('Y-m-d', strtotime($yearA->fechainicio . ' +1 year'));
        $nextBefore = $this->exerciseStarting($own, $nextStart);

        // different balances in each company: A sells and spends, B only lends
        $a = $this->subaccounts($yearA);
        $this->createEntry($yearA, [[$a['bank'], 1000, 0], [$a['capital'], 0, 1000]]);
        $this->createEntry($yearA, [[$a['bank'], 300, 0], [$a['sales'], 0, 300]]);
        $this->createEntry($yearA, [[$a['expense'], 120, 0], [$a['bank'], 0, 120]]);
        $b = $this->subaccounts($yearB);
        $this->createEntry($yearB, [[$b['bank'], 75, 0], [$b['capital'], 0, 75]]);
        $balanceA = $this->trialBalance($yearA);
        $balanceB = $this->trialBalance($yearB);
        $snapshotB = $this->exerciseSnapshot($yearB);
        foreach (['facturascli', 'facturasprov'] as $table) {
            $this->editable[$table] = (new DataBase())->select('SELECT idfactura, idestado FROM ' . $table
                . ' WHERE editable = ' . (new DataBase())->var2str(true)
                . ' AND codejercicio = ' . (new DataBase())->var2str($yearA->codejercicio));
        }

        $accountant = ['EditEjercicio', 'ListEjercicio', 'EditAsiento', 'ListAsiento'];
        $user = $this->createFullAccessUser([$own, $other], $accountant);
        $this->login($user->nick, 'Demo1234!');
        $this->selectCompany($own);

        // the fiscal year of another company is refused before the core runs
        $response = $this->exerciseAction($yearA, 'close-exercise', ['codejercicio' => $yearB->codejercicio]);
        self::assertSame(403, $response['status']);
        self::assertSame(Ejercicio::EXERCISE_STATUS_OPEN, Ejercicio::find($yearB->codejercicio)->estado);

        // an invoice without entry stops the native closing, which leaves nothing behind
        $pending = $this->createDocument('FacturaCliente', $own, [10.0], '', false);
        $this->exerciseAction($yearA, 'close-exercise', ['copysubaccounts' => '1']);
        self::assertSame(Ejercicio::EXERCISE_STATUS_OPEN, Ejercicio::find($yearA->codejercicio)->estado);
        self::assertSame(0, $this->generatedEntries($yearA->codejercicio));
        self::assertTrue((bool)FacturaCliente::find($pending->idfactura)->editable);
        $this->purgeDocuments();

        // closing
        $this->exerciseAction($yearA, 'close-exercise', ['copysubaccounts' => '1']);
        $nextYear = $this->exerciseStarting($own, $nextStart);
        self::assertNotNull($nextYear, 'the closing opens the next year of A');
        $next = $nextYear->codejercicio;
        if (null === $nextBefore) {
            $this->newExercise = $next;
        }
        self::assertSame(Ejercicio::EXERCISE_STATUS_CLOSED, Ejercicio::find($yearA->codejercicio)->estado);
        $generated = Asiento::all([
            Where::eq('codejercicio', $yearA->codejercicio),
            Where::in('operacion', [Asiento::OPERATION_REGULARIZATION, Asiento::OPERATION_CLOSING]),
        ]);
        self::assertCount(2, $generated, 'regularization and closing entries');
        $opening = Asiento::findWhere([
            Where::eq('codejercicio', $next), Where::eq('operacion', Asiento::OPERATION_OPENING),
        ]);
        self::assertNotNull($opening, 'the opening entry goes to the next year of A');
        foreach (array_merge($generated, [$opening]) as $entry) {
            self::assertSame($own, (int)$entry->idempresa);
            $this->assertBalanced($entry);
        }
        // A's result (300 - 120) is regularized and the bank balance opens the next year
        $this->assertLine($opening, $a['bank']->codsubcuenta, 1180.0);
        // the trial balance without closing entries keeps the figures of the year
        self::assertSame($balanceA, $this->trialBalance($yearA));

        // B keeps its open year, its entries and its balances
        self::assertSame($snapshotB, $this->exerciseSnapshot($yearB));
        self::assertSame($balanceB, $this->trialBalance($yearB));

        // a closed year takes no new entries from the native entry form
        $marker = 'MC closed year ' . random_int(100000, 999999);
        $page = $this->request('GET', '/EditAsiento');
        $data = $this->formFields($page['body'], 'accEntryForm');
        $data = array_merge($data, ['action' => 'save-doc', 'idempresa' => (string)$own, 'concepto' => $marker,
            'fecha' => $yearA->fechafin]);
        $this->request('POST', '/EditAsiento', [
            'action' => 'save-doc', 'code' => '', 'multireqtoken' => $data['multireqtoken'] ?? '',
            'data' => json_encode($data),
        ]);
        self::assertNull(Asiento::findWhere([Where::eq('concepto', $marker)]), 'no entry in a closed year');

        // reopening removes the generated entries and keeps the balances
        $this->exerciseAction($yearA, 'open-exercise', ['delete-closing' => '1', 'delete-opening' => '1']);
        self::assertSame(Ejercicio::EXERCISE_STATUS_OPEN, Ejercicio::find($yearA->codejercicio)->estado);
        self::assertSame(0, $this->generatedEntries($yearA->codejercicio));
        self::assertSame(0, $this->generatedEntries($next));
        self::assertSame($balanceA, $this->trialBalance($yearA));
        self::assertSame($snapshotB, $this->exerciseSnapshot($yearB));
    }

    private function assertBalanced(Asiento $entry): void
    {
        $debit = 0.0;
        $credit = 0.0;
        foreach ($entry->getLines() as $line) {
            $debit += (float)$line->debe;
            $credit += (float)$line->haber;
        }
        self::assertEqualsWithDelta($debit, $credit, 0.001, $entry->concepto . ' is balanced');
        self::assertGreaterThan(0, $debit);
    }

    private function assertLine(Asiento $entry, string $codsubcuenta, float $debit): void
    {
        $total = 0.0;
        foreach ($entry->getLines() as $line) {
            if ($line->codsubcuenta === $codsubcuenta) {
                $total += (float)$line->debe - (float)$line->haber;
            }
        }
        // the demo data may have moved the same account: compare what this test added at least
        self::assertGreaterThanOrEqual($debit - 0.001, $total);
    }

    private function createEntry(Ejercicio $exercise, array $lines): void
    {
        $entry = new Asiento();
        $entry->codejercicio = $exercise->codejercicio;
        $entry->idempresa = $exercise->idempresa;
        $entry->fecha = date('Y-m-d', strtotime($exercise->fechainicio . ' +1 month'));
        $entry->concepto = self::$marker;
        $entry->importe = array_sum(array_column($lines, 1));
        CompanyContext::withoutContext(function () use ($entry, $lines) {
            self::assertTrue($entry->save());
            foreach ($lines as [$subaccount, $debit, $credit]) {
                $line = new Partida();
                $line->idasiento = $entry->idasiento;
                $line->codsubcuenta = $subaccount->codsubcuenta;
                $line->idsubcuenta = $subaccount->idsubcuenta;
                $line->concepto = self::$marker;
                $line->debe = $debit;
                $line->haber = $credit;
                self::assertTrue($line->save());
            }
        });
        $this->entries[] = (int)$entry->idasiento;
    }

    private function currentExercise(int $companyId): Ejercicio
    {
        $exercise = Ejercicio::findWhere([
            Where::eq('idempresa', $companyId),
            Where::lte('fechainicio', date('Y-m-d')),
            Where::gte('fechafin', date('Y-m-d')),
        ]);
        self::assertNotNull($exercise);
        self::assertSame(Ejercicio::EXERCISE_STATUS_OPEN, $exercise->estado);

        return $exercise;
    }

    private function exerciseStarting(int $companyId, string $start): ?Ejercicio
    {
        return Ejercicio::findWhere([Where::eq('idempresa', $companyId), Where::eq('fechainicio', $start)]);
    }

    private function exerciseAction(Ejercicio $exercise, string $action, array $fields): array
    {
        $url = '/EditEjercicio?code=' . rawurlencode($exercise->codejercicio);
        $page = $this->pageToken($url);

        // closing copies the whole accounting plan to the next year: it may take a while
        return $this->request('POST', $url, $fields + [
            'action' => $action, 'activetab' => 'EditEjercicio', 'codejercicio' => $exercise->codejercicio,
        ] + $page['fields'], [], 600);
    }

    /** @return array<string, string|int> */
    private function exerciseSnapshot(Ejercicio $exercise): array
    {
        $row = (new DataBase())->select('SELECT COUNT(DISTINCT a.idasiento) AS n, COALESCE(SUM(p.debe), 0) AS d,'
            . ' COALESCE(SUM(p.haber), 0) AS h FROM asientos a LEFT JOIN partidas p ON p.idasiento = a.idasiento'
            . ' WHERE a.codejercicio = ' . (new DataBase())->var2str($exercise->codejercicio))[0];

        return [
            'estado' => Ejercicio::find($exercise->codejercicio)->estado,
            'entries' => (int)$row['n'],
            'debit' => round((float)$row['d'], 2),
            'credit' => round((float)$row['h'], 2),
        ];
    }

    private function generatedEntries(string $codejercicio): int
    {
        return Asiento::count([Where::eq('codejercicio', $codejercicio), Where::in('operacion', self::GENERATED)]);
    }

    /** @return array<string, Subcuenta> */
    private function subaccounts(Ejercicio $exercise): array
    {
        $accounts = [];
        foreach (['bank' => '572', 'capital' => '100', 'sales' => '700', 'expense' => '629'] as $key => $prefix) {
            $accounts[$key] = Subcuenta::findWhere([
                Where::eq('codejercicio', $exercise->codejercicio),
                Where::like('codsubcuenta', $prefix . '%'),
            ], ['codsubcuenta' => 'ASC']);
            self::assertNotNull($accounts[$key], $prefix . ' in ' . $exercise->codejercicio);
        }

        return $accounts;
    }

    /** @return array<string, float> balance by subaccount, without closing entries */
    private function trialBalance(Ejercicio $exercise): array
    {
        $balances = [];
        $rows = AccountingReportService::rows($exercise->codejercicio, $exercise->fechainicio, $exercise->fechafin);
        foreach ($rows as $row) {
            $balances[$row['code']] = round((float)$row['closing'], 2);
        }
        ksort($balances);

        return $balances;
    }
}
