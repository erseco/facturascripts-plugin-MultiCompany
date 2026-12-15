<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\FormaPago;

/**
 * Request-local defaults of the active company.
 *
 * FacturaScripts keeps global default settings (warehouse, payment method,
 * default company). They belong to the last company configured, so a document
 * created after switching would use another company's defaults. They are
 * replaced in memory for this request only and never persisted.
 */
final class CompanyDefaults
{
    public static function apply(): void
    {
        $companyId = CompanyContext::companyId();
        if (null === $companyId) {
            return;
        }

        Tools::settingsSet('default', 'idempresa', $companyId);

        $warehouse = Almacen::findWhere([Where::eq('idempresa', $companyId)]);
        if (null !== $warehouse) {
            Tools::settingsSet('default', 'codalmacen', $warehouse->codalmacen);
        }

        $payment = FormaPago::findWhere([Where::eq('idempresa', $companyId)]);
        if (null !== $payment) {
            Tools::settingsSet('default', 'codpago', $payment->codpago);
        }
    }
}
