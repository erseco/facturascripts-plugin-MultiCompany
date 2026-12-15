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
        return [
            Tools::trans('concept'),
            Tools::trans('documents'),
            Tools::trans('base'),
            Tools::trans('tax'),
            Tools::trans('surcharge'),
            Tools::trans('withholdings'),
            Tools::trans('total'),
        ];
    }

    /** Same figures as the page: totals per side, then the per-rate breakdown. */
    protected function exportRows(): array
    {
        $headers = $this->exportHeaders();
        $row = function (string $concept, $count, $base, $tax, $surcharge, $irpf, $total) use ($headers): array {
            $amount = fn ($value) => null === $value ? '' : $this->formatAmount((float)$value);

            return array_combine($headers, [
                $concept, (string)$count, $amount($base), $amount($tax), $amount($surcharge), $amount($irpf),
                $amount($total),
            ]);
        };

        $rows = [];
        foreach (['sales' => 'sales-tax', 'purchases' => 'purchase-tax'] as $key => $label) {
            $data = $this->summary[$key];
            $rows[] = $row(
                Tools::trans($label),
                $data['count'],
                $data['base'],
                $data['tax'],
                $data['surcharge'],
                $data['irpf'],
                $data['total']
            );
        }
        $rows[] = $row(Tools::trans('tax-difference'), '', null, $this->summary['difference'], null, null, null);

        foreach (['sales' => 'sales-tax', 'purchases' => 'purchase-tax'] as $key => $label) {
            foreach ($this->summary[$key]['rates'] as $rate) {
                $concept = Tools::trans($label) . ' ' . $rate['rate'] . ' %'
                    . ($rate['surcharge_rate'] > 0 ? ' + ' . $rate['surcharge_rate'] . ' %' : '');
                $rows[] = $row($concept, '', $rate['base'], $rate['tax'], $rate['surcharge'], null, null);
            }
            if (false === $this->summary[$key]['breakdown_complete']) {
                $rows[] = $row(Tools::trans('multicompany-breakdown-incomplete'), '', null, null, null, null, null);
            }
        }

        return $rows;
    }

    protected function getReportType(): string
    {
        return AccountingReportService::TYPE_TAX;
    }
}
