<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\Base\Controller;
use FacturaScripts\Core\Tools;
use FacturaScripts\Dinamic\Lib\ExportManager;

/**
 * Shared controller for the company-scoped accounting reports.
 *
 * All reports read the fiscal years of the active company only and validate
 * the requested exercise against it. They are management summaries, not
 * official annual accounts or tax filings.
 */
abstract class AccountingReportController extends Controller
{
    /** @var string */
    public $exerciseCode = '';

    /** @var bool Include regularization and closing entries (trial balance). */
    public $withClosing = false;

    /** @var array */
    public $exercises = [];

    /** @var string */
    public $fromDate = '';

    /** @var string */
    public $reportType = '';

    /** @var array */
    public $rows = [];

    /** @var array */
    public $summary = [];

    /** @var array */
    public $totals = [];

    /** @var string */
    public $toDate = '';

    /** @var string */
    public $warning = '';

    /** @var string Export format selected for this request. */
    protected $exportOption = 'PDF';

    abstract protected function buildReport(string $codejercicio, string $from, string $to): void;

    abstract protected function exportHeaders(): array;

    abstract protected function exportRows(): array;

    abstract protected function getReportType(): string;

    public function privateCore(&$response, $user, $permissions)
    {
        parent::privateCore($response, $user, $permissions);
        $this->setTemplate('AccountingReport');
        $this->reportType = $this->getReportType();

        $companyId = (int)CompanyContext::companyId();
        if (empty($companyId)) {
            $this->warning = 'multicompany-no-companies';
            return;
        }

        $this->exercises = AccountingReportService::exercises($companyId);
        if (empty($this->exercises)) {
            $this->warning = 'no-data';
            return;
        }

        $code = (string)$this->request->queryOrInput('codejercicio', '');
        if ('' === $code) {
            $code = $this->exercises[0]->codejercicio;
        }
        $exercise = AccountingReportService::selectedExercise($code, $companyId);
        $this->exerciseCode = $exercise->codejercicio;

        $range = ReportDateRange::resolve(
            (string)$exercise->fechainicio,
            (string)$exercise->fechafin,
            (string)$this->request->queryOrInput('desde', ''),
            (string)$this->request->queryOrInput('hasta', '')
        );
        $this->warning = $range['warning'];
        $this->fromDate = $range['from'];
        $this->toDate = $range['to'];
        $this->withClosing = '1' === (string)$this->request->queryOrInput('closing', '');

        $this->buildReport($this->exerciseCode, $this->fromDate, $this->toDate);

        if ('export' === (string)$this->request->queryOrInput('action', '')) {
            // never export another period than the one the user asked for
            if ('' !== $this->warning) {
                Tools::log()->warning('multicompany-export-invalid-period');
                return;
            }
            $this->exportAction($response);
        }
    }

    protected function exportAction(&$response): void
    {
        if (false === $this->permissions->allowExport) {
            Tools::log()->warning('no-print-permission');
            return;
        }

        $option = strtoupper((string)$this->request->queryOrInput('option', 'PDF'));
        if (false === in_array($option, ['CSV', 'PDF'], true)) {
            $option = 'PDF';
        }
        $this->exportOption = $option;

        $title = $this->title . ' ' . $this->exerciseCode . ' (' . $this->fromDate . ' - ' . $this->toDate . ')';
        $export = new ExportManager();
        $export->setCompany((int)$this->empresa->idempresa);
        $export->newDoc($option, $title);
        $export->addTablePage($this->exportHeaders(), $this->exportRows(), [], $title);
        $export->show($response);
        $this->setTemplate(false);
    }

    /** Numeric values for CSVs, localized money for PDFs. */
    protected function formatAmount(float $value): string
    {
        return 'CSV' === $this->exportOption ?
            number_format($value, 2, '.', '') :
            Tools::money($value);
    }
}
