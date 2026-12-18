<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Model\Join;

use FacturaScripts\Core\Model\Join\VarianteProducto as CoreVarianteProducto;
use FacturaScripts\Plugins\MultiCompany\Lib\Catalog;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;

/** Both ListProducto and WidgetVariante use this join before limiting the results. */
class VarianteProducto extends CoreVarianteProducto
{
    protected function getSQLFrom(): string
    {
        $from = parent::getSQLFrom();
        $company = CompanyContext::companyId();
        return null === $company ? $from : $from . ' INNER JOIN ' . Catalog::TABLE
            . ' mc ON mc.idproducto = variantes.idproducto AND mc.idempresa = ' . $company;
    }
}
