<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

/**
 * PHPUnit bootstrap for the plugin tests.
 *
 * It is meant to be copied into the core Test/ directory: FS_FOLDER is the
 * FacturaScripts root, with the plugin installed at Plugins/MultiCompany.
 */

define('FS_FOLDER', __DIR__ . '/..');

require_once FS_FOLDER . '/vendor/autoload.php';

if (file_exists(FS_FOLDER . '/config.php')) {
    require_once FS_FOLDER . '/config.php';
}

// Defaults for runs without config.php (pure unit tests).
defined('FS_LANG') || define('FS_LANG', 'es_ES');
defined('FS_TIMEZONE') || define('FS_TIMEZONE', 'Europe/Madrid');
defined('FS_NF0') || define('FS_NF0', 2);
defined('FS_NF1') || define('FS_NF1', ',');
defined('FS_NF2') || define('FS_NF2', '.');
defined('FS_CODPAIS') || define('FS_CODPAIS', 'ESP');
defined('FS_CURRENCY_POS') || define('FS_CURRENCY_POS', 'right');
defined('FS_ITEM_LIMIT') || define('FS_ITEM_LIMIT', 50);

date_default_timezone_set(FS_TIMEZONE);

/** @var Composer\Autoload\ClassLoader $loader */
$loader = require FS_FOLDER . '/vendor/autoload.php';
$loader->addPsr4('FacturaScripts\\Core\\', FS_FOLDER . '/Core');
$loader->addPsr4('FacturaScripts\\Dinamic\\', FS_FOLDER . '/Dinamic');
$loader->addPsr4('FacturaScripts\\Plugins\\MultiCompany\\', FS_FOLDER . '/Plugins/MultiCompany');

// Make the schema deterministic in the test process: the plugin adds columns
// to the core empresas table after deployment, and a cached schema or a stale
// db-updater marker would hide them from the fixtures.
if (class_exists('\\FacturaScripts\\Dinamic\\Model\\Empresa')) {
    try {
        \FacturaScripts\Core\DbUpdater::rebuild();
        \FacturaScripts\Core\Cache::delete('model-fields-Empresa');
        \FacturaScripts\Core\Cache::delete('model-Empresa-list');
        new \FacturaScripts\Dinamic\Model\Empresa();
    } catch (\Throwable $exception) {
        // no database available: pure unit tests still run
    }
}

// Register plugin extensions and model guards lazily from the fixtures, so the
// first initialization happens inside the test process and is covered by it.

// Fixture helpers: PHPUnit only discovers *Test.php files.
foreach (['MultiCompanyFixtures', 'HttpTestClient'] as $helper) {
    if (is_file(__DIR__ . '/Plugins/' . $helper . '.php')) {
        require_once __DIR__ . '/Plugins/' . $helper . '.php';
    }
}
