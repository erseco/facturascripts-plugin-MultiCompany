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
use FacturaScripts\Plugins\MultiCompany\Init;
use FacturaScripts\Plugins\MultiCompany\Lib\DemoData;
use FacturaScripts\Plugins\MultiCompany\Lib\PluginState;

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

if (in_array('--ecosystem', $argv, true)) {
    $json = file_get_contents(__DIR__ . '/../blueprint-ecosystem.json');
    $blueprint = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    foreach (['ServiceRenewals', 'ModelosIGIC', 'QuickCreate', 'CommandPalette'] as $name) {
        $pattern = '#^https://github\.com/erseco/facturascripts-plugin-' . $name . '/archive/[a-f0-9]{40}\.zip$#D';
        $urls = preg_grep($pattern, $blueprint['plugins']);
        if (1 !== count($urls)) {
            throw new RuntimeException('Expected one pinned archive for ' . $name);
        }

        $zip = tempnam(sys_get_temp_dir(), 'mc-test-');
        try {
            if (!copy(reset($urls), $zip) || !Plugins::add($zip, $name . '.zip', true) || !Plugins::enable($name)) {
                throw new RuntimeException('Could not install ' . $name);
            }
        } finally {
            unlink($zip);
        }
    }
    Plugins::deploy(true, true);
}

// The first HTTP request normally runs the update. CLI provisioning runs before that request.
(new Init())->update();
if (!PluginState::isInstalled()) {
    fwrite(STDERR, "[setup-multicompany] Plugin tables are not ready.\n");
    exit(1);
}

// explicit demo mode: the demo controller is only reachable when this is enabled
$settings = new FacturaScripts\Dinamic\Model\Settings();
$settings->load('MultiCompany');
$settings->name = 'MultiCompany';
$settings->demo_enabled = '1';
$settings->save();

try {
    foreach (DemoData::install() as $message) {
        echo '[setup-multicompany] ' . $message . "\n";
    }
} catch (Throwable $exception) {
    echo '[setup-multicompany] ERROR: demo provisioning failed: ' . get_class($exception) . ': '
        . $exception->getMessage() . ' at ' . $exception->getFile() . ':' . $exception->getLine() . "\n";
    exit(1);
}

echo "[setup-multicompany] Demo ready. Login at http://localhost:8080 with admin/admin\n";
$demoNicks = array_map(static function ($account) {
    return $account['nick'];
}, array_filter(DemoData::accounts(), static function ($account) {
    return $account['demo'];
}));
echo '[setup-multicompany] Demo users (password Demo1234!): ' . implode(', ', $demoNicks) . "\n";
