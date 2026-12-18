<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib\AjaxForms;

use FacturaScripts\Core\Lib\AjaxForms\PurchasesModalHTML as CorePurchasesModalHTML;
use FacturaScripts\Dinamic\Model\Proveedor;

class PurchasesModalHTML extends CorePurchasesModalHTML
{
    use CatalogProducts;

    private const PURCHASE = true;

    protected static function modalProveedores(string $url): string
    {
        return Proveedor::inCatalogDialog(static fn () => parent::modalProveedores($url));
    }
}
