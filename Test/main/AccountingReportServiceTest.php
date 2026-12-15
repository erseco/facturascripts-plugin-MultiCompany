<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\KernelException;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\MultiCompanyDemoRecord;
use FacturaScripts\Plugins\MultiCompany\Lib\AccountingReportService;
use FacturaScripts\Plugins\MultiCompany\Lib\DemoData;
use PHPUnit\Framework\TestCase;

final class AccountingReportServiceTest extends TestCase
{
    use MultiCompanyFixtures;

    protected function setUp(): void
    {
        $this->setUpFixtures();
        DemoData::install();
    }

    protected function tearDown(): void
    {
        $this->tearDownFixtures();
    }

    public function testAggregationsAreCompanyScoped(): void
    {
        $atlantico = $this->companyId('atlantico');
        $teide = $this->companyId('teide');
        $exerciseA = $this->exercise($atlantico);
        $exerciseB = $this->exercise($teide);

        $rows = AccountingReportService::rows(
            $exerciseA->codejercicio,
            $exerciseA->fechainicio,
            $exerciseA->fechafin
        );
        self::assertNotEmpty($rows);

        $totals = AccountingReportService::totals($rows);
        self::assertSame(0.0, (float)$totals['balance'], 'a balanced entry must have a zero total balance');

        $balance = AccountingReportService::balanceSheet($rows);
        self::assertArrayHasKey('difference', $balance);
        self::assertArrayHasKey('total-passive', $balance);

        $profit = AccountingReportService::profitAndLoss($rows);
        self::assertArrayHasKey('result', $profit);

        $tax = AccountingReportService::taxSummary(
            $atlantico,
            $exerciseA->codejercicio,
            $exerciseA->fechainicio,
            $exerciseA->fechafin
        );
        self::assertGreaterThanOrEqual(1, $tax['sales']['count']);

        $this->expectException(KernelException::class);
        AccountingReportService::selectedExercise($exerciseB->codejercicio, $atlantico);
    }

    public function testOwnExerciseIsAccepted(): void
    {
        $atlantico = $this->companyId('atlantico');
        $exercise = $this->exercise($atlantico);

        self::assertSame(
            $exercise->codejercicio,
            AccountingReportService::selectedExercise($exercise->codejercicio, $atlantico)->codejercicio
        );
    }

    private function companyId(string $key): int
    {
        $record = MultiCompanyDemoRecord::findRecord('company', $key);
        self::assertNotNull($record);

        return (int)$record->idrecord;
    }

    private function exercise(int $companyId): Ejercicio
    {
        $exercise = Ejercicio::findWhere([Where::eq('idempresa', $companyId)]);
        self::assertNotNull($exercise);

        return $exercise;
    }
}
