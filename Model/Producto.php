<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Model;

use FacturaScripts\Core\Model\Producto as CoreProducto;
use FacturaScripts\Core\Where;
use FacturaScripts\Plugins\MultiCompany\Lib\Catalog;
use FacturaScripts\Plugins\MultiCompany\Lib\CatalogRecord;

class Producto extends CoreProducto
{
    use CatalogRecord;

    public function test(): bool
    {
        if (
            $this->nostock && null !== $this->idproducto
            && !Catalog::canRemoveStock(Where::eq('idproducto', $this->idproducto))
        ) {
            return false;
        }

        return parent::test();
    }
}
