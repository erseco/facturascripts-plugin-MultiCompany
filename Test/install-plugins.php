<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

/**
 * Enables and deploys the plugins listed in Test/Plugins/install-plugins.txt
 * and provisions the minimum core data needed by the tests.
 */

if (PHP_SAPI !== 'cli') {
    exit("This script must be run from the command line.\n");
}

define('FS_FOLDER', dirname(__DIR__));

$listFile = __DIR__ . '/Plugins/install-plugins.txt';
if (false === file_exists($listFile)) {
    echo "No install-plugins.txt found, nothing to do.\n";
    exit(0);
}

if (false === file_exists(FS_FOLDER . '/config.php')) {
    echo "No config.php found, skipping plugin installation.\n";
    exit(0);
}

/** @var Composer\Autoload\ClassLoader $loader */
$loader = require FS_FOLDER . '/vendor/autoload.php';
require_once FS_FOLDER . '/config.php';

$loader->addPsr4('FacturaScripts\\Core\\', FS_FOLDER . '/Core');
$loader->addPsr4('FacturaScripts\\Dinamic\\', FS_FOLDER . '/Dinamic');

use FacturaScripts\Core\Kernel;
use FacturaScripts\Core\Plugins;

Kernel::init();

// Table creation order is not guaranteed while provisioning; disable FK checks
// so SQLite and MySQL can create every core table, then restore them.
$toolsDb = new FacturaScripts\Core\Base\DataBase();
$toolsDb->connect();
$isSqlite = 'sqlite' === FacturaScripts\Core\Tools::config('db_type');
$toolsDb->exec($isSqlite ? 'PRAGMA foreign_keys = OFF' : 'SET FOREIGN_KEY_CHECKS = 0');

$plugins = array_filter(array_map('trim', (array)file($listFile)));
echo 'Plugins to install: ' . implode(', ', $plugins) . "\n";

foreach ($plugins as $plugin) {
    $loader->addPsr4('FacturaScripts\\Plugins\\' . $plugin . '\\', FS_FOLDER . '/Plugins/' . $plugin);
}

$changes = false;
foreach ($plugins as $plugin) {
    if (false === is_dir(FS_FOLDER . '/Plugins/' . $plugin)) {
        echo " - {$plugin}: ERROR, not found at Plugins/{$plugin}\n";
        exit(1);
    }

    if (in_array($plugin, Plugins::enabled(), true)) {
        echo " - {$plugin}: already enabled\n";
        continue;
    }

    if (false === Plugins::enable($plugin)) {
        echo " - {$plugin}: ERROR, could not be enabled\n";
        exit(1);
    }

    echo " - {$plugin}: enabled\n";
    $changes = true;
}

if ($changes) {
    Plugins::deploy(true, true);
    echo "Dinamic deployed.\n";
}

// Minimum provisioning: create core tables and default data when the
// installation was initialized from the command line.
$baseModels = [
    'AttachedFile', 'Diario', 'EstadoDocumento', 'FormaPago', 'Impuesto',
    'Retencion', 'Serie', 'Provincia', 'Empresa', 'Ejercicio', 'Almacen',
];
foreach ($baseModels as $name) {
    $className = '\\FacturaScripts\\Dinamic\\Model\\' . $name;
    if (class_exists($className)) {
        new $className();
    }
}

if (class_exists('ParseCsv\\Csv')) {
    $db = new FacturaScripts\Core\Base\DataBase();
    $db->connect();
    $seedTables = [
        'divisas', 'impuestos', 'retenciones', 'diarios', 'series',
        'formaspago', 'estados_documentos', 'almacenes',
    ];
    foreach ($seedTables as $tableName) {
        $seedSql = FacturaScripts\Core\Lib\Import\CSVImport::updateTableSQL($tableName);
        if ('' !== $seedSql) {
            $db->exec($seedSql);
        }
    }
    echo "Seed data restored.\n";
}

$modelFiles = FacturaScripts\Core\Tools::folderScan(FacturaScripts\Core\Tools::folder('Core', 'Model'));
sort($modelFiles);
foreach ($modelFiles as $fileName) {
    if ('.php' !== substr($fileName, -4)) {
        continue;
    }

    $className = '\\FacturaScripts\\Dinamic\\Model\\' . substr($fileName, 0, -4);
    if (
        false === class_exists($className)
        || false === is_subclass_of($className, FacturaScripts\Core\Template\ModelClass::class)
        || (new ReflectionClass($className))->isAbstract()
    ) {
        continue;
    }

    new $className();
}
echo "Core tables ready.\n";

$codpais = FacturaScripts\Core\DataSrc\Paises::default()->codpais;
$defaultsFile = FS_FOLDER . '/Core/Data/Codpais/' . $codpais . '/default.json';
if (file_exists($defaultsFile)) {
    $defaultValues = json_decode((string)file_get_contents($defaultsFile), true) ?? [];
    foreach ($defaultValues as $group => $values) {
        foreach ($values as $key => $value) {
            FacturaScripts\Core\Tools::settingsSet($group, $key, $value);
        }
    }
}

$idempresa = FacturaScripts\Core\Tools::settings('default', 'idempresa', 1);
foreach (FacturaScripts\Dinamic\Model\Almacen::all() as $warehouse) {
    if ((int)$warehouse->idempresa === (int)$idempresa) {
        FacturaScripts\Core\Tools::settingsSet('default', 'codalmacen', $warehouse->codalmacen);
    }
}

FacturaScripts\Core\Tools::settingsSave();
echo "Default settings ready.\n";

$toolsDb->exec($isSqlite ? 'PRAGMA foreign_keys = ON' : 'SET FOREIGN_KEY_CHECKS = 1');
echo "Done.\n";
