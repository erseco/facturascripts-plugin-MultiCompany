<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\Tools;

/**
 * Migration from 0.1: the selection signing secret lived in MyFiles, inside
 * the web root, and the Docker deployment served it over HTTP.
 *
 * The file is deleted and the generated signing key is rotated, so tokens
 * signed with the exposed secret are rejected and every user selects a
 * company again. Assignments, branding and accounting records are untouched.
 */
final class SecurityMigration
{
    public const LEGACY_FILE = 'multicompany.secret';

    /** Returns true when a legacy secret was found and removed. */
    public static function run(): bool
    {
        $path = Tools::folder('MyFiles', self::LEGACY_FILE);
        clearstatcache(true, $path);
        if (false === is_file($path)) {
            return false;
        }

        $legacy = trim((string)@file_get_contents($path));
        $configured = Tools::config('multicompany_secret');
        if (
            is_string($configured)
            && '' !== $legacy
            && hash_equals($legacy, trim($configured))
        ) {
            throw new \RuntimeException('multicompany-legacy-secret-reused');
        }

        if (false === @unlink($path)) {
            throw new \RuntimeException('multicompany-legacy-secret-remove-failed');
        }

        SelectionSecret::rotateGeneratedKey();
        Tools::log()->critical('multicompany-legacy-secret-removed');

        return true;
    }
}
