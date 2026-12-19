<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Model;

use FacturaScripts\Core\Model\Variante as CoreVariante;
use FacturaScripts\Core\Where;
use FacturaScripts\Plugins\MultiCompany\Lib\Catalog;
use FacturaScripts\Plugins\MultiCompany\Lib\CatalogSearch;

class Variante extends CoreVariante
{
    use CatalogSearch;

    public function delete(): bool
    {
        return Catalog::canRemoveStock(Where::eq('referencia', $this->referencia)) && parent::delete();
    }
}
