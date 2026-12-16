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

class TrialBalance extends AccountingReportController
{
    public function getPageData(): array
    {
        $data = parent::getPageData();
        $data['menu'] = 'accounting';
        $data['title'] = 'trial-balance';
        $data['icon'] = 'fa-solid fa-scale-balanced';

        return $data;
    }

    protected function buildReport(string $codejercicio, string $from, string $to): void
    {
        $this->rows = AccountingReportService::rows($codejercicio, $from, $to, $this->withClosing);
        $this->totals = AccountingReportService::totals($this->rows);
    }

    protected function exportHeaders(): array
    {
        return [
            Tools::trans('subaccount'),
            Tools::trans('description'),
            Tools::trans('opening-balance'),
            Tools::trans('debit'),
            Tools::trans('credit'),
            Tools::trans('closing-balance'),
        ];
    }

    protected function exportRows(): array
    {
        $headers = $this->exportHeaders();
        $rows = [];
        foreach ($this->rows as $row) {
            $rows[] = [
                $headers[0] => $row['code'],
                $headers[1] => $row['description'],
                $headers[2] => $this->formatAmount((float)$row['opening']),
                $headers[3] => $this->formatAmount((float)$row['debit']),
                $headers[4] => $this->formatAmount((float)$row['credit']),
                $headers[5] => $this->formatAmount((float)$row['closing']),
            ];
        }

        $rows[] = [
            $headers[0] => '',
            $headers[1] => Tools::trans('total'),
            $headers[2] => $this->formatAmount((float)$this->totals['opening']),
            $headers[3] => $this->formatAmount((float)$this->totals['debit']),
            $headers[4] => $this->formatAmount((float)$this->totals['credit']),
            $headers[5] => $this->formatAmount((float)$this->totals['closing']),
        ];

        return $rows;
    }

    protected function getReportType(): string
    {
        return AccountingReportService::TYPE_TRIAL;
    }
}
