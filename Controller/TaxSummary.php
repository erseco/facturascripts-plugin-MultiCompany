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
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;

class TaxSummary extends AccountingReportController
{
    public function getPageData(): array
    {
        $data = parent::getPageData();
        $data['menu'] = 'accounting';
        $data['title'] = 'tax-summary';
        $data['icon'] = 'fa-solid fa-percent';

        return $data;
    }

    protected function buildReport(string $codejercicio, string $from, string $to): void
    {
        $this->summary = AccountingReportService::taxSummary(
            (int)CompanyContext::companyId(),
            $codejercicio,
            $from,
            $to
        );
    }

    protected function exportHeaders(): array
    {
        return [Tools::trans('concept'), Tools::trans('base'), Tools::trans('tax'), Tools::trans('total')];
    }

    protected function exportRows(): array
    {
        $headers = $this->exportHeaders();
        $rows = [];
        foreach (['sales' => 'sales-tax', 'purchases' => 'purchase-tax'] as $key => $label) {
            $data = $this->summary[$key];
            $rows[] = [
                $headers[0] => Tools::trans($label),
                $headers[1] => $this->formatAmount((float)$data['base']),
                $headers[2] => $this->formatAmount((float)$data['tax']),
                $headers[3] => $this->formatAmount((float)$data['total']),
            ];
        }
        $rows[] = [
            $headers[0] => Tools::trans('tax-difference'),
            $headers[1] => '',
            $headers[2] => $this->formatAmount((float)$this->summary['difference']),
            $headers[3] => '',
        ];

        return $rows;
    }

    protected function getReportType(): string
    {
        return AccountingReportService::TYPE_TAX;
    }
}
