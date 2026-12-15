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

class BalanceSheet extends AccountingReportController
{
    public function getPageData(): array
    {
        $data = parent::getPageData();
        $data['menu'] = 'accounting';
        $data['title'] = 'balance-sheet';
        $data['icon'] = 'fa-solid fa-file-invoice';

        return $data;
    }

    protected function buildReport(string $codejercicio, string $from, string $to): void
    {
        $this->rows = AccountingReportService::rows($codejercicio, $from, $to);
        $this->summary = AccountingReportService::balanceSheet($this->rows);
    }

    protected function exportHeaders(): array
    {
        return [Tools::trans('concept'), Tools::trans('amount')];
    }

    protected function exportRows(): array
    {
        $headers = $this->exportHeaders();
        $rows = [];
        foreach (['assets', 'liabilities', 'equity', 'result'] as $key) {
            $rows[] = [$headers[0] => Tools::trans($key), $headers[1] => Tools::money($this->summary[$key])];
        }
        $rows[] = [
            $headers[0] => Tools::trans('total-passive'),
            $headers[1] => Tools::money($this->summary['total-passive']),
        ];
        $rows[] = [
            $headers[0] => Tools::trans('difference'),
            $headers[1] => Tools::money($this->summary['difference']),
        ];

        return $rows;
    }

    protected function getReportType(): string
    {
        return AccountingReportService::TYPE_BALANCE;
    }
}
