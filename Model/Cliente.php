<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Model;

use FacturaScripts\Core\Model\Cliente as CoreCliente;
use FacturaScripts\Plugins\MultiCompany\Lib\CatalogRecord;
use FacturaScripts\Plugins\MultiCompany\Lib\CatalogSearch;

class Cliente extends CoreCliente
{
    use CatalogRecord;
    use CatalogSearch;
}
