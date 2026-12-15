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

        $start = $this->normalizeDate($exercise->fechainicio);
        $end = $this->normalizeDate($exercise->fechafin);
        $from = $this->normalizeDate((string)$this->request->queryOrInput('desde', $start));
        $to = $this->normalizeDate((string)$this->request->queryOrInput('hasta', $end));

        if (null === $from || null === $to || $from > $to) {
            $this->warning = 'invalid-date-range';
            $from = $start;
            $to = $end;
        } elseif ($from < $start || $to > $end) {
            $this->warning = 'date-out-of-exercise';
            $from = max($from, $start);
            $to = min($to, $end);
        }
        $this->fromDate = $from;
        $this->toDate = $to;

        $this->buildReport($this->exerciseCode, $this->fromDate, $this->toDate);

        if ('export' === (string)$this->request->queryOrInput('action', '')) {
            $this->exportAction($response);
        }
    }

    private function normalizeDate(string $date): ?string
    {
        $time = strtotime($date);

        return false === $time ? null : date('Y-m-d', $time);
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
