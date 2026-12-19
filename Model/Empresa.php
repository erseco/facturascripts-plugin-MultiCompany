<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Model;

use FacturaScripts\Core\Model\Empresa as CoreEmpresa;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;

/**
 * Core creates both resources for the new company, even when the admin is working in another one.
 *
 * @property string|null $mc_color
 * @property string|null $mc_label
 * @property string|null $mc_display_name
 * @property int|null $mc_idlogo
 */
class Empresa extends CoreEmpresa
{
    protected function createPaymentMethods(): bool
    {
        return CompanyContext::isAdmin()
            ? CompanyContext::withoutContext(fn () => parent::createPaymentMethods())
            : parent::createPaymentMethods();
    }

    protected function createWarehouse(): bool
    {
        return CompanyContext::isAdmin()
            ? CompanyContext::withoutContext(fn () => parent::createWarehouse())
            : parent::createWarehouse();
    }
}
