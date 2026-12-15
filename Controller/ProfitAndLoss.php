<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Controller;

use FacturaScripts\Core\Tools;
use FacturaScripts\Plugins\MultiCompany\Lib\AccountingReportController;
use FacturaScripts\Plugins\MultiCompany\Lib\AccountingReportService;

class ProfitAndLoss extends AccountingReportController
{
    public function getPageData(): array
    {
        $data = parent::getPageData();
        $data['menu'] = 'accounting';
        $data['title'] = 'profit-and-loss';
        $data['icon'] = 'fa-solid fa-chart-line';

        return $data;
    }

    protected function buildReport(string $codejercicio, string $from, string $to): void
    {
        $this->rows = AccountingReportService::rows($codejercicio, $from, $to);
        $this->summary = AccountingReportService::profitAndLoss($this->rows);
    }

    protected function exportHeaders(): array
    {
        return [Tools::trans('subaccount'), Tools::trans('description'), Tools::trans('amount')];
    }

    protected function exportRows(): array
    {
        $headers = $this->exportHeaders();
        $rows = [];
        foreach ($this->summary['expenses'] as $row) {
            $rows[] = [
                $headers[0] => $row['code'],
                $headers[1] => $row['description'],
                $headers[2] => Tools::money($row['balance']),
            ];
        }
        foreach ($this->summary['income'] as $row) {
            $rows[] = [
                $headers[0] => $row['code'],
                $headers[1] => $row['description'],
                $headers[2] => Tools::money(-1 * $row['balance']),
            ];
        }
        $rows[] = [
            $headers[0] => '',
            $headers[1] => Tools::trans('result'),
            $headers[2] => Tools::money($this->summary['result']),
        ];

        return $rows;
    }

    protected function getReportType(): string
    {
        return AccountingReportService::TYPE_PROFIT;
    }
}
