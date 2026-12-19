<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\Base\DataBase;

/**
 * Runtime state of the plugin authorization storage.
 *
 * MISSING means the plugin table has not been created yet (installation or
 * upgrade). ERROR means the database could not be queried, which must never
 * be treated as "no restrictions".
 */
final class PluginState
{
    public const ERROR = 'error';
    public const MISSING = 'missing';
    public const READY = 'ready';

    /** @var string|null */
    private static $status;

    public static function isInstalled(): bool
    {
        return self::status() === self::READY;
    }

    public static function markError(string $message = ''): void
    {
        self::$status = self::ERROR;
        if ('' !== $message) {
            \FacturaScripts\Core\Tools::log()->critical('multicompany-state-error: ' . $message);
        }
    }

    public static function reset(): void
    {
        self::$status = null;
    }

    public static function status(): string
    {
        if (null !== self::$status) {
            return self::$status;
        }

        try {
            $dataBase = new DataBase();
            $dataBase->connect();
            self::$status = $dataBase->tableExists('multicompany_user_company')
                && $dataBase->tableExists(Catalog::TABLE) ? self::READY : self::MISSING;
        } catch (\Throwable $exception) {
            self::$status = self::ERROR;
            \FacturaScripts\Core\Tools::log()->critical('multicompany-state-database-error');
        }

        return self::$status;
    }
}
