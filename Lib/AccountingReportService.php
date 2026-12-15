<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\DbQuery;
use FacturaScripts\Core\KernelException;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\FacturaProveedor;
use FacturaScripts\Dinamic\Model\Subcuenta;

/**
 * Company-scoped accounting aggregations built from the native models.
 *
 * These are management summaries, not official annual accounts or tax
 * filings. Every query is limited to one fiscal year of the active company.
 */
final class AccountingReportService
{
    public const TYPE_BALANCE = 'balance';
    public const TYPE_PROFIT = 'profit';
    public const TYPE_TAX = 'tax';
    public const TYPE_TRIAL = 'trial';

    /** @return Ejercicio[] */
    public static function exercises(int $companyId): array
    {
        return Ejercicio::all([Where::eq('idempresa', $companyId)], ['fechainicio' => 'DESC']);
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     *
     * @return array<string, mixed>
     */
    public static function balanceSheet(array $rows): array
    {
        $groups = [
            '1' => ['key' => 'equity', 'label' => 'equity', 'value' => 0.0],
            '2' => ['key' => 'assets', 'label' => 'fixed-assets', 'value' => 0.0],
            '3' => ['key' => 'assets', 'label' => 'stocks', 'value' => 0.0],
            '4' => ['key' => 'liabilities', 'label' => 'creditors', 'value' => 0.0],
            '5' => ['key' => 'assets', 'label' => 'treasury', 'value' => 0.0],
            '6' => ['key' => 'expenses', 'label' => 'expenses', 'value' => 0.0],
            '7' => ['key' => 'income', 'label' => 'income', 'value' => 0.0],
        ];

        foreach ($rows as $row) {
            $group = substr((string)$row['code'], 0, 1);
            if (false === isset($groups[$group])) {
                continue;
            }

            $groups[$group]['value'] += (float)$row['balance'];
        }

        $assets = $groups['2']['value'] + $groups['3']['value'] + $groups['5']['value'];
        $liabilities = -1 * $groups['4']['value'];
        $equity = -1 * $groups['1']['value'];
        $result = -1 * ($groups['6']['value'] + $groups['7']['value']);
        $passive = $liabilities + $equity + $result;

        return [
            'assets' => $assets,
            'equity' => $equity,
            'liabilities' => $liabilities,
            'result' => $result,
            'total-passive' => $passive,
            'difference' => round($assets - $passive, 2),
            'groups' => $groups,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     *
     * @return array<string, mixed>
     */
    public static function profitAndLoss(array $rows): array
    {
        $expenses = [];
        $income = [];
        foreach ($rows as $row) {
            $group = substr((string)$row['code'], 0, 1);
            if ('6' === $group) {
                $expenses[] = $row;
            } elseif ('7' === $group) {
                $income[] = $row;
            }
        }

        $expenseTotal = array_sum(array_column($expenses, 'balance'));
        $incomeTotal = -1 * array_sum(array_column($income, 'balance'));

        return [
            'expenses' => $expenses,
            'expense-total' => $expenseTotal,
            'income' => $income,
            'income-total' => $incomeTotal,
            'result' => $incomeTotal - $expenseTotal,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function rows(string $codejercicio, string $from, string $to): array
    {
        $raw = DbQuery::table('partidas')
            ->selectRaw('partidas.codsubcuenta, SUM(partidas.debe) AS debe, SUM(partidas.haber) AS haber')
            ->join('asientos', 'partidas.idasiento', 'asientos.idasiento')
            ->where([
                Where::eq('asientos.codejercicio', $codejercicio),
                Where::gte('asientos.fecha', $from),
                Where::lte('asientos.fecha', $to),
            ])
            ->groupBy('codsubcuenta')
            ->orderBy('codsubcuenta')
            ->get();

        $subaccounts = [];
        foreach (Subcuenta::all([Where::eq('codejercicio', $codejercicio)]) as $subaccount) {
            $subaccounts[$subaccount->codsubcuenta] = $subaccount;
        }

        $rows = [];
        foreach ($raw as $item) {
            $subaccount = $subaccounts[$item['codsubcuenta']] ?? null;
            $debit = (float)$item['debe'];
            $credit = (float)$item['haber'];
            $rows[] = [
                'account' => null === $subaccount
                    ? substr((string)$item['codsubcuenta'], 0, 3)
                    : $subaccount->codcuenta,
                'balance' => round($debit - $credit, 2),
                'code' => (string)$item['codsubcuenta'],
                'credit' => round($credit, 2),
                'debit' => round($debit, 2),
                'description' => null === $subaccount ? '' : $subaccount->descripcion,
            ];
        }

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
     * Sales and purchase tax summary for one company and fiscal year.
     *
     * @return array<string, mixed>
     */
    public static function taxSummary(int $companyId, string $codejercicio, string $from, string $to): array
    {
        $where = [
            Where::eq('idempresa', $companyId),
            Where::eq('codejercicio', $codejercicio),
            Where::gte('fecha', $from),
            Where::lte('fecha', $to),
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
     * @return array<string, mixed>
     */
    public static function totals(array $rows): array
    {
        $debit = array_sum(array_column($rows, 'debit'));
        $credit = array_sum(array_column($rows, 'credit'));

        return [
            'balance' => round($debit - $credit, 2),
            'credit' => round($credit, 2),
            'debit' => round($debit, 2),
        ];
    }

    /**
     * @param array<int, object> $documents
     *
     * @return array<string, float|int>
     */
    private static function documentTotals(array $documents): array
    {
        $base = 0.0;
        $tax = 0.0;
        $total = 0.0;
        $rates = [];
        foreach ($documents as $document) {
            $base += (float)$document->neto;
            $tax += (float)$document->totaliva + (float)$document->totalrecargo;
            $total += (float)$document->total;

            foreach ($document->getLines() as $line) {
                $rate = (string)(float)$line->iva;
                if (false === isset($rates[$rate])) {
                    $rates[$rate] = ['base' => 0.0, 'tax' => 0.0];
                }
                $lineBase = (float)$line->pvptotal;
                $rates[$rate]['base'] += $lineBase;
                $rates[$rate]['tax'] += $lineBase * (float)$line->iva / 100;
            }
        }

        ksort($rates);

        return [
            'base' => round($base, 2),
            'count' => count($documents),
            'rates' => $rates,
            'tax' => round($tax, 2),
            'total' => round($total, 2),
        ];
    }
}
