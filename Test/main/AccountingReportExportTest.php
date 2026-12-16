<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\Tools;
use FacturaScripts\Plugins\MultiCompany\Controller\TaxSummary;
use FacturaScripts\Plugins\MultiCompany\Controller\TrialBalance;
use FacturaScripts\Plugins\MultiCompany\Lib\AccountingReportController;
use PHPUnit\Framework\TestCase;

final class AccountingReportExportTest extends TestCase
{
    private const TRIAL_ROWS = [
        [
            'account' => '430',
            'closing' => 1151.75,
            'code' => '4300000001',
            'credit' => 0.0,
            'debit' => 151.25,
            'description' => 'Clientes',
            'opening' => 1000.5,
        ],
    ];

    private const TRIAL_TOTALS = [
        'closing' => 1151.75,
        'credit' => 0.0,
        'debit' => 151.25,
        'opening' => 1000.5,
    ];

    public function testTrialBalanceCsvContainsExactMonetaryValues(): void
    {
        $controller = new TrialBalance('TrialBalance');
        $controller->rows = self::TRIAL_ROWS;
        $controller->totals = self::TRIAL_TOTALS;
        $this->setExportOption($controller, 'CSV');

        $headers = $this->exportHeaders($controller);
        $rows = $this->exportRows($controller);

        self::assertSame(Tools::trans('opening-balance'), $headers[2]);
        self::assertSame(Tools::trans('closing-balance'), $headers[5]);
        self::assertSame('1000.50', $rows[0][$headers[2]]);
        self::assertSame('151.25', $rows[0][$headers[3]]);
        self::assertSame('0.00', $rows[0][$headers[4]]);
        self::assertSame('1151.75', $rows[0][$headers[5]]);

        $totals = $rows[count($rows) - 1];
        self::assertSame(Tools::trans('total'), $totals[$headers[1]]);
        self::assertSame('1000.50', $totals[$headers[2]]);
        self::assertSame('151.25', $totals[$headers[3]]);
        self::assertSame('1151.75', $totals[$headers[5]]);
    }

    public function testTrialBalancePdfUsesLocalizedMoney(): void
    {
        $controller = new TrialBalance('TrialBalance');
        $controller->rows = self::TRIAL_ROWS;
        $controller->totals = self::TRIAL_TOTALS;
        $this->setExportOption($controller, 'PDF');

        $headers = $this->exportHeaders($controller);
        $rows = $this->exportRows($controller);

        self::assertSame(Tools::money(1000.5), $rows[0][$headers[2]]);
        self::assertSame(Tools::money(151.25), $rows[0][$headers[3]]);
        self::assertSame(Tools::money(1151.75), $rows[0][$headers[5]]);
    }

    public function testTaxSummaryCsvUsesPlainNumbers(): void
    {
        $controller = new TaxSummary('TaxSummary');
        $controller->summary = [
            'difference' => 15.5,
            'sales' => [
                'base' => 100.0, 'breakdown_complete' => true, 'count' => 2, 'irpf' => 0.0,
                'rates' => [['base' => 100.0, 'rate' => 21.0, 'surcharge' => 0.0, 'surcharge_rate' => 0.0,
                    'tax' => 21.0]],
                'surcharge' => 0.0, 'tax' => 21.0, 'total' => 121.0,
            ],
            'purchases' => [
                'base' => 50.0, 'breakdown_complete' => false, 'count' => 1, 'irpf' => 5.0, 'rates' => [],
                'surcharge' => 1.0, 'tax' => 5.5, 'total' => 56.5,
            ],
        ];
        $this->setExportOption($controller, 'CSV');

        $headers = $this->exportHeaders($controller);
        $rows = $this->exportRows($controller);

        // the export carries the same figures as the page
        self::assertSame('2', $rows[0][$headers[1]]);
        self::assertSame('100.00', $rows[0][$headers[2]]);
        self::assertSame('21.00', $rows[0][$headers[3]]);
        self::assertSame('121.00', $rows[0][$headers[6]]);
        self::assertSame('1.00', $rows[1][$headers[4]]);
        self::assertSame('5.00', $rows[1][$headers[5]]);
        self::assertSame('15.50', $rows[2][$headers[3]]);
        self::assertStringContainsString('21 %', $rows[3][$headers[0]]);
        self::assertSame('100.00', $rows[3][$headers[2]]);
        self::assertSame(Tools::trans('multicompany-breakdown-incomplete'), $rows[4][$headers[0]]);
    }

    private function exportHeaders(AccountingReportController $controller): array
    {
        $method = new \ReflectionMethod($controller, 'exportHeaders');
        $method->setAccessible(true);

        return $method->invoke($controller);
    }

    private function exportRows(AccountingReportController $controller): array
    {
        $method = new \ReflectionMethod($controller, 'exportRows');
        $method->setAccessible(true);

        return $method->invoke($controller);
    }

    private function setExportOption(AccountingReportController $controller, string $option): void
    {
        $property = new \ReflectionProperty(AccountingReportController::class, 'exportOption');
        $property->setAccessible(true);
        $property->setValue($controller, $option);
    }
}
