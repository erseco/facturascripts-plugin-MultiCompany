<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

use FacturaScripts\Core\DbQuery;
use FacturaScripts\Core\Kernel;
use FacturaScripts\Core\Plugins;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Cliente;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\MultiCompanyUserCompany;
use FacturaScripts\Dinamic\Model\Producto;
use FacturaScripts\Dinamic\Model\Proveedor;
use FacturaScripts\Dinamic\Model\User;
use FacturaScripts\Plugins\MultiCompany\Init;
use FacturaScripts\Plugins\MultiCompany\Lib\Catalog;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\PluginState;

if ('cli' !== PHP_SAPI || !defined('FS_FOLDER')) {
    exit(1);
}

require FS_FOLDER . '/vendor/autoload.php';
require FS_FOLDER . '/config.php';

$check = static function (bool $ok, string $step): void {
    if (!$ok) {
        throw new RuntimeException($step);
    }
};

$saveMaster = static function (string $class, string $field, string $value) use ($check) {
    $model = new $class();
    $model->{$field} = $value;
    if ($model instanceof Producto) {
        $model->referencia = $value;
    } else {
        $model->cifnif = '';
    }
    $check($model->save(), 'Saving ' . $class);
    return $model;
};

Kernel::init();
if ('install' === $argv[1]) {
    $check(Plugins::add($argv[2], 'MultiCompany.zip', true), 'Installing ZIP');
    $check(Plugins::enable('MultiCompany'), 'Enabling MultiCompany');
    Plugins::deploy(true, true);
    exit(0);
}

// A new process must load the classes that came from the newly installed ZIP.
Plugins::init();
$check(Plugins::isEnabled('MultiCompany') && PluginState::isInstalled(), 'Plugin not initialized');
$company = (int)Empresa::all()[0]->idempresa;
$masters = [Cliente::class => 'nombre', Proveedor::class => 'nombre', Producto::class => 'descripcion'];

if ('seed' === $argv[1]) {
    $user = new User();
    $user->nick = 'MCPackage';
    $user->email = 'mc-package@example.invalid';
    $user->admin = false;
    $user->setPassword(bin2hex(random_bytes(16)) . 'A1!');
    $check($user->save(), 'Saving user');
    $assignment = new MultiCompanyUserCompany();
    $assignment->idempresa = $company;
    $assignment->nick = $user->nick;
    $check($assignment->save(), 'Saving assignment');

    foreach ($masters as $class => $field) {
        $saveMaster($class, $field, 'MC-PACK');
    }
    exit(0);
}

$check(in_array($argv[1], ['fresh', 'upgrade'], true), 'Unknown check');
$check(0 === DbQuery::table(Catalog::TABLE)->count(), 'Unexpected automatic assignments');
$check(!class_exists(\FacturaScripts\Plugins\MultiCompany\Lib\DemoData::class), 'Demo code found');
$upgrade = 'upgrade' === $argv[1];
if ($upgrade) {
    $user = User::find('MCPackage');
    $check($user && !$user->admin, 'Missing user or changed permissions');
    $assignments = MultiCompanyUserCompany::allWhereEq('nick', $user->nick);
    $check(1 === count($assignments) && $company === (int)$assignments[0]->idempresa, 'Changed assignments');
}

CompanyContext::runFor($company, static function () use ($masters, $upgrade, $check, $saveMaster): void {
    if ($upgrade) {
        foreach ($masters as $class => $field) {
            $records = $class::all([Where::eq($field, 'MC-PACK')]);
            $check(1 === count($records), 'Lost or duplicated ' . $class);
            $model = $records[0];
            $check(!Catalog::contains($model), 'Assigned by migration');
            $check(Catalog::assign($model, true) && Catalog::contains($model), 'Cannot recover ' . $class);
        }
    }

    foreach ($masters as $class => $field) {
        $check(Catalog::contains($saveMaster($class, $field, 'MC-NEW')), 'Missing initial link for ' . $class);
    }
});

(new Init())->update();
$check(($upgrade ? 6 : 3) === DbQuery::table(Catalog::TABLE)->count(), 'Lost links on second update');
echo "Package $argv[1] OK\n";
