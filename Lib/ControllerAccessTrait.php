<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\Session;

/**
 * Minimal private-core setup for plugin pages that must be reachable by any
 * authenticated user, even when their role does not grant the page.
 *
 * Only pages that expose data the user is already authorized to see use this
 * trait: the company selection and the company home.
 */
trait ControllerAccessTrait
{
    protected function prepareCore(&$response, $user, $permissions): void
    {
        $this->permissions = $permissions;
        Session::set('permissions', $permissions);
        $this->response = &$response;
        $this->user = $user;
        $this->multiRequestProtection->addSeed($user->nick);
    }
}
