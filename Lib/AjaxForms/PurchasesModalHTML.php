<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib\AjaxForms;

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\Lib\AjaxForms\PurchasesModalHTML as CorePurchasesModalHTML;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Proveedor;

class PurchasesModalHTML extends CorePurchasesModalHTML
{
    use CatalogProducts;

    private const PURCHASE = true;

    private static function productSource(DataBase $db, int $company): array
    {
        $where = [Where::eq('p.secompra', true)];
        $join = ' LEFT JOIN productosprov pp ON pp.referencia = v.referencia'
            . ' AND pp.codproveedor = ' . $db->var2str(self::$codproveedor)
            . ' AND pp.coddivisa = ' . $db->var2str(self::$coddivisa);
        if (self::$comprado) {
            $where[] = Where::eq('pp.codproveedor', self::$codproveedor);
        }

        return [', pp.refproveedor, pp.neto', $join, $where];
    }

    protected static function modalProveedores(string $url): string
    {
        return Proveedor::inCatalogDialog(static fn () => parent::modalProveedores($url));
    }
}
