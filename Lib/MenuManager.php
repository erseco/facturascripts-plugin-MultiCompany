<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\Lib\MenuManager as CoreMenuManager;
use FacturaScripts\Core\Model\User;

/**
 * The menu of a restricted user leaves out the pages that MultiCompany would
 * deny them (administrative pages, unsupported plugin pages), even when their
 * role grants them: a link that always ends in a denial is not offered.
 * Whatever reads the menu (the command palette, for instance) inherits it.
 */
class MenuManager extends CoreMenuManager
{
    protected function getUserAccess(User $user): array
    {
        $access = parent::getUserAccess($user);
        if ($user->admin || false === PluginState::isInstalled()) {
            return $access;
        }

        return array_values(array_filter($access, static function ($page) {
            return ControllerPolicy::isAllowedForRestricted((string)$page);
        }));
    }
}
