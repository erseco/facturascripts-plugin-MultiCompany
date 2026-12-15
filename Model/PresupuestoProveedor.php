<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Model;

use FacturaScripts\Core\Model\PresupuestoProveedor as CorePresupuestoProveedor;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyDefaults;

class PresupuestoProveedor extends CorePresupuestoProveedor
{
    use CompanyDefaults;
}
