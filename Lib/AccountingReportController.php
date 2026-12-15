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

        $from = (string)$this->request->queryOrInput('desde', $exercise->fechainicio);
        $to = (string)$this->request->queryOrInput('hasta', $exercise->fechafin);
        if (false === strtotime($from) || false === strtotime($to) || strtotime($from) > strtotime($to)) {
            $this->warning = 'invalid-date-range';
            $from = $exercise->fechainicio;
            $to = $exercise->fechafin;
        }
        $this->fromDate = $from;
        $this->toDate = $to;

        $this->buildReport($this->exerciseCode, $this->fromDate, $this->toDate);

        if ('export' === (string)$this->request->queryOrInput('action', '')) {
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

        $export = new ExportManager();
        $export->setCompany((int)$this->empresa->idempresa);
        $export->newDoc($option, $this->title);
        $export->addTablePage($this->exportHeaders(), $this->exportRows(), [], $this->title);
        $export->show($response);
        $this->setTemplate(false);
    }
}
