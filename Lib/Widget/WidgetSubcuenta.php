<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib\Widget;

use FacturaScripts\Core\DbQuery;
use FacturaScripts\Core\Lib\Widget\WidgetSubcuenta as CoreWidgetSubcuenta;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;

/**
 * The sub-account picker of shared records (families, products, taxes) has
 * no company of its own: the core then offers every company's fiscal years,
 * and searches the sub-accounts, balances included, of whichever year the
 * browser sends. In a company context it works on the active company only.
 */
class WidgetSubcuenta extends CoreWidgetSubcuenta
{
    public function subcuentas(string $query = '', string $codejercicio = '', string $sort = 'ref-asc'): array
    {
        $companyId = CompanyContext::companyId();
        if (null === $companyId) {
            return parent::subcuentas($query, $codejercicio, $sort);
        }

        $this->idempresa = $companyId;
        $exercises = array_column(
            DbQuery::table('ejercicios')->select('codejercicio')->whereEq('idempresa', $companyId)->get(),
            'codejercicio'
        );
        if ('' !== $codejercicio && false === in_array($codejercicio, $exercises, true)) {
            return [];
        }

        // the selected sub-account is loaded by its code, which every fiscal year repeats
        return array_values(array_filter(
            parent::subcuentas($query, $codejercicio, $sort),
            static fn ($subaccount) => in_array($subaccount->codejercicio, $exercises, true)
        ));
    }

    protected function renderExerciseFilter(): string
    {
        $this->idempresa = CompanyContext::companyId() ?? $this->idempresa;
        return parent::renderExerciseFilter();
    }
}
