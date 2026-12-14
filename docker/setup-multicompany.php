<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

/**
 * Development environment setup: enables MultiCompany, deploys it and creates
 * the fictional demo companies, users and assignments.
 *
 * Run from POST_CONFIGURE_COMMANDS in docker-compose.yml.
 */

if (PHP_SAPI !== 'cli') {
    exit("This script must be run from the command line.\n");
}

define('FS_FOLDER', '/var/www/html');

require_once FS_FOLDER . '/vendor/autoload.php';
require_once FS_FOLDER . '/config.php';

use FacturaScripts\Core\Kernel;
use FacturaScripts\Core\Plugins;
use FacturaScripts\Plugins\MultiCompany\Lib\DemoData;

Kernel::init();
if (false === in_array('MultiCompany', Plugins::enabled(), true)) {
    echo "[setup-multicompany] Enabling MultiCompany plugin...\n";
    if (false === Plugins::enable('MultiCompany')) {
        echo "[setup-multicompany] ERROR: could not enable the plugin.\n";
        exit(1);
    }
    Plugins::deploy(true, true);
} else {
    echo "[setup-multicompany] Plugin already enabled.\n";
}

// force the plugin table and the branding columns to exist
new FacturaScripts\Dinamic\Model\MultiCompanyUserCompany();

// drop cached schema/data of empresas so the new branding columns are visible
FacturaScripts\Core\Cache::delete('model-fields-Empresa');
FacturaScripts\Core\Cache::delete('model-Empresa-list');

new FacturaScripts\Dinamic\Model\Empresa();

foreach (DemoData::install() as $message) {
    echo '[setup-multicompany] ' . $message . "\n";
}

echo "[setup-multicompany] Demo ready. Login at http://localhost:8080 with admin/admin\n";
echo "[setup-multicompany] Demo users (password Demo1234!): contable, restringido, sinempresa\n";
