<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\Base\DataBase;

/**
 * Runtime checks shared by the gate and the company context.
 */
final class PluginState
{
    private static $installed;

    /**
     * True when the plugin table exists. Until the plugin has been deployed
     * there is no company restriction to apply, so the gate stays out of the
     * way instead of locking everybody out of the application.
     */
    public static function isInstalled(): bool
    {
        if (null !== self::$installed) {
            return self::$installed;
        }

        try {
            $dataBase = new DataBase();
            $dataBase->connect();
            self::$installed = $dataBase->tableExists('multicompany_user_company');
        } catch (\Throwable $exception) {
            self::$installed = false;
        }

        return self::$installed;
    }

    public static function reset(): void
    {
        self::$installed = null;
    }
}
