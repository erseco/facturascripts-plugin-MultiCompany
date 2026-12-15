<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\KernelException;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Asiento;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\FacturaProveedor;
use FacturaScripts\Dinamic\Model\Partida;
use FacturaScripts\Dinamic\Model\Subcuenta;

/**
 * Company-scoped accounting aggregations built from the native models.
 *
 * The trial balance follows the classic "sumas y saldos" semantics: opening
 * balance, period movements and closing balance per subaccount. The tax
 * summary is a management summary of issued invoices, not a tax return.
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
    public static function rows(string $codejercicio, string $from, string $to): array
    {
        $fromSql = self::sqlDate($from);
        $toSql = self::sqlDate($to);
        $opening = self::aggregate($codejercicio, '', $fromSql, true);
        $period = self::aggregate($codejercicio, $fromSql, $toSql, false);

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
    private static function aggregate(string $codejercicio, string $from, string $to, bool $opening): array
    {
        $where = [Where::eq('codejercicio', $codejercicio)];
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
        $base = 0.0;
        $irpf = 0.0;
        $surcharge = 0.0;
        $tax = 0.0;
        $total = 0.0;
        $rates = [];
        foreach ($documents as $document) {
            $factor = empty($document->tasaconv) ? 1 : 1 / (float)$document->tasaconv;
            $base += (float)$document->neto * $factor;
            $tax += (float)$document->totaliva * $factor;
            $surcharge += (float)$document->totalrecargo * $factor;
            $irpf += (float)$document->totalirpf * $factor;
            $total += !empty($document->totaleuros) ? (float)$document->totaleuros : (float)$document->total * $factor;

            foreach ($document->getLines() as $line) {
                $rate = (string)(float)$line->iva;
                if (false === isset($rates[$rate])) {
                    $rates[$rate] = ['base' => 0.0, 'tax' => 0.0];
                }
                $lineBase = (float)$line->pvptotal * $factor;
                $rates[$rate]['base'] += $lineBase;
                $rates[$rate]['tax'] += $lineBase * (float)$line->iva / 100;
                $rates[$rate]['tax'] += $lineBase * (float)$line->recargo / 100;
            }
        }

        ksort($rates);

        return [
            'base' => round($base, 2),
            'count' => count($documents),
            'irpf' => round($irpf, 2),
            'rates' => $rates,
            'surcharge' => round($surcharge, 2),
            'tax' => round($tax, 2),
            'total' => round($total, 2),
        ];
    }

    private static function sqlDate(string $date): string
    {
        $time = strtotime($date);

        return false === $time ? '' : date('Y-m-d', $time);
    }
}
