<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\Lib\MultiRequestProtection;
use FacturaScripts\Core\Session;

final class CompanySwitchForm extends MultiRequestProtection
{
    /** Template controllers before core f637dff19 leave the user seed empty. */
    public function token(): string
    {
        if ('' !== self::$seed) {
            return $this->newToken();
        }

        $this->addSeed(Session::user()->nick);
        try {
            return $this->newToken();
        } finally {
            // Other forms on this page still belong to the rendering controller.
            $this->clearSeed();
        }
    }
}
