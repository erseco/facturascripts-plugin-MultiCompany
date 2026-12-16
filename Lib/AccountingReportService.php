<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\KernelException;
use FacturaScripts\Core\Lib\Calculator;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Asiento;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\FacturaProveedor;
use FacturaScripts\Dinamic\Model\Partida;
use FacturaScripts\Dinamic\Model\Subcuenta;

/**
 * Company-scoped, read-only accounting aggregations built from native data.
 *
 * The core has no trial balance, so this one only sums the persisted entry
 * lines: opening balance (before the period), period movements and closing
 * balance per subaccount. Regularization (R) and closing (C) entries are left
 * out unless requested, so the balances before the year-end closing are
 * shown, as in a usual "sumas y saldos" report.
 *
 * The tax summary is a management summary of issued invoices, not a tax
 * return: the official settlement is the native tax regularization. Totals
 * are the persisted invoice amounts; the per-rate breakdown comes from the
 * native Calculator::getSubtotals(), which only reads, and an invoice whose
 * breakdown no longer matches its stored totals is left out of it.
 */
final class AccountingReportService
{
    public const TYPE_TAX = 'tax';
    public const TYPE_TRIAL = 'trial';

    /** @return Ejercicio[] */
    public static function exercises(int $companyId): array
    {
        return Ejercicio::all([Where::eq('idempresa', $companyId)], ['fechainicio' => 'DESC']);
    }

    /**
     * Trial balance rows with opening, period and closing balances.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function rows(string $codejercicio, string $from, string $to, bool $withClosing = false): array
    {
        $fromSql = self::sqlDate($from);
        $toSql = self::sqlDate($to);
        $opening = self::aggregate($codejercicio, '', $fromSql, true, $withClosing);
        $period = self::aggregate($codejercicio, $fromSql, $toSql, false, $withClosing);

        $subaccounts = [];
        foreach (Subcuenta::all([Where::eq('codejercicio', $codejercicio)]) as $subaccount) {
            $subaccounts[$subaccount->codsubcuenta] = $subaccount;
        }

        $rows = [];
        foreach (array_unique(array_merge(array_keys($opening), array_keys($period))) as $code) {
            $subaccount = $subaccounts[$code] ?? null;
            $openingAmount = round(($opening[$code]['debit'] ?? 0) - ($opening[$code]['credit'] ?? 0), 2);
            $debit = round($period[$code]['debit'] ?? 0, 2);
            $credit = round($period[$code]['credit'] ?? 0, 2);
            $rows[] = [
                'account' => null === $subaccount ? substr((string)$code, 0, 3) : $subaccount->codcuenta,
                'closing' => round($openingAmount + $debit - $credit, 2),
                'code' => (string)$code,
                'credit' => $credit,
                'debit' => $debit,
                'description' => null === $subaccount ? '' : $subaccount->descripcion,
                'opening' => $openingAmount,
            ];
        }

        usort($rows, static function ($first, $second) {
            return strcmp($first['code'], $second['code']);
        });

        return $rows;
    }

    public static function selectedExercise(string $code, int $companyId): Ejercicio
    {
        $exercise = new Ejercicio();
        if (false === $exercise->load($code) || (int)$exercise->idempresa !== $companyId) {
            throw new KernelException('AccessDenied', Tools::trans('multicompany-access-denied'));
        }

        return $exercise;
    }

    /**
     * Management tax summary of issued sales and purchase invoices.
     *
     * Input tax is the tax charged on purchase invoices; it is not a statement
     * about its deductibility. Draft invoices are excluded.
     *
     * @return array<string, mixed>
     */
    public static function taxSummary(int $companyId, string $codejercicio, string $from, string $to): array
    {
        $where = [
            Where::eq('idempresa', $companyId),
            Where::eq('codejercicio', $codejercicio),
            Where::eq('editable', false),
            Where::gte('fecha', self::sqlDate($from)),
            Where::lte('fecha', self::sqlDate($to)),
        ];

        $sales = self::documentTotals(FacturaCliente::all($where));
        $purchases = self::documentTotals(FacturaProveedor::all($where));

        return [
            'sales' => $sales,
            'purchases' => $purchases,
            'difference' => round($sales['tax'] - $purchases['tax'], 2),
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     *
     * @return array<string, float>
     */
    public static function totals(array $rows): array
    {
        $opening = array_sum(array_column($rows, 'opening'));
        $debit = array_sum(array_column($rows, 'debit'));
        $credit = array_sum(array_column($rows, 'credit'));
        $closing = array_sum(array_column($rows, 'closing'));

        return [
            'closing' => round($closing, 2),
            'credit' => round($credit, 2),
            'debit' => round($debit, 2),
            'opening' => round($opening, 2),
        ];
    }

    /**
     * Aggregates native Asiento and Partida models, without engine-specific
     * query builder features, so the report works on MySQL/MariaDB and SQLite.
     *
     * @return array<string, array{debit: float, credit: float}>
     */
    private static function aggregate(
        string $codejercicio,
        string $from,
        string $to,
        bool $opening,
        bool $withClosing
    ): array {
        $where = [Where::eq('codejercicio', $codejercicio)];
        if (false === $withClosing) {
            $where[] = Where::sub([
                Where::isNull('operacion'),
                Where::orNotIn('operacion', [Asiento::OPERATION_REGULARIZATION, Asiento::OPERATION_CLOSING]),
            ]);
        }
        if ('' !== $from) {
            $where[] = Where::gte('fecha', $from);
        }
        $where[] = $opening ? Where::lt('fecha', $to) : Where::lte('fecha', $to);

        $ids = [];
        foreach (Asiento::all($where) as $entry) {
            $ids[] = (int)$entry->idasiento;
        }

        $result = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach (Partida::all([Where::in('idasiento', $chunk)]) as $line) {
                $code = (string)$line->codsubcuenta;
                if (false === isset($result[$code])) {
                    $result[$code] = ['credit' => 0.0, 'debit' => 0.0];
                }
                $result[$code]['debit'] += (float)$line->debe;
                $result[$code]['credit'] += (float)$line->haber;
            }
        }

        return $result;
    }

    /**
     * @param array<int, object> $documents
     *
     * @return array<string, mixed>
     */
    private static function documentTotals(array $documents): array
    {
        $totals = ['base' => 0.0, 'irpf' => 0.0, 'surcharge' => 0.0, 'tax' => 0.0, 'total' => 0.0];
        $rates = [];
        $complete = true;
        foreach ($documents as $document) {
            $factor = empty($document->tasaconv) ? 1 : 1 / (float)$document->tasaconv;
            $totals['base'] += (float)$document->neto * $factor;
            $totals['tax'] += (float)$document->totaliva * $factor;
            $totals['surcharge'] += (float)$document->totalrecargo * $factor;
            $totals['irpf'] += (float)$document->totalirpf * $factor;
            $totals['total'] += !empty($document->totaleuros) ?
                (float)$document->totaleuros :
                (float)$document->total * $factor;

            $subtotals = Calculator::getSubtotals($document, $document->getLines());
            if (false === self::matchesStoredTotals($subtotals, $document)) {
                $complete = false;
                continue;
            }

            foreach ($subtotals['iva'] as $line) {
                $key = (float)$line['iva'] . '|' . (float)$line['recargo'];
                $rates[$key] = $rates[$key] ?? [
                    'base' => 0.0, 'rate' => (float)$line['iva'], 'surcharge' => 0.0,
                    'surcharge_rate' => (float)$line['recargo'], 'tax' => 0.0,
                ];
                $rates[$key]['base'] += $line['neto'] * $factor;
                $rates[$key]['tax'] += $line['totaliva'] * $factor;
                $rates[$key]['surcharge'] += $line['totalrecargo'] * $factor;
            }
        }

        ksort($rates, SORT_NATURAL);
        foreach ($rates as $key => $rate) {
            foreach (['base', 'surcharge', 'tax'] as $field) {
                $rates[$key][$field] = round($rate[$field], 2);
            }
        }

        return array_map(static fn ($value) => round($value, 2), $totals) + [
            'breakdown_complete' => $complete,
            'count' => count($documents),
            'rates' => array_values($rates),
        ];
    }

    /** A historical invoice whose lines no longer give its stored totals is not broken down. */
    private static function matchesStoredTotals(array $subtotals, $document): bool
    {
        foreach (['neto' => 'neto', 'totaliva' => 'totaliva', 'totalrecargo' => 'totalrecargo'] as $key => $field) {
            if (abs((float)$subtotals[$key] - (float)$document->{$field}) >= 0.01) {
                return false;
            }
        }

        return true;
    }

    private static function sqlDate(string $date): string
    {
        $time = strtotime($date);

        return false === $time ? '' : date('Y-m-d', $time);
    }
}
