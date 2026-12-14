<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

namespace FacturaScripts\Plugins\MultiCompany;

use FacturaScripts\Core\Html;
use FacturaScripts\Core\Template\InitClass;
use FacturaScripts\Core\Tools;
use FacturaScripts\Plugins\MultiCompany\Extension\Controller\EditEmpresa as EditEmpresaExtension;
use FacturaScripts\Plugins\MultiCompany\Extension\Controller\EditUser as EditUserExtension;
use FacturaScripts\Plugins\MultiCompany\Extension\Controller\EditController as EditControllerExtension;
use FacturaScripts\Plugins\MultiCompany\Extension\Controller\ListController as ListControllerExtension;
use FacturaScripts\Plugins\MultiCompany\Extension\Model\Empresa as EmpresaExtension;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyBranding;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyCatalog;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyGate;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyWriteGuard;
use FacturaScripts\Plugins\MultiCompany\Lib\DocumentConversionGuard;
use FacturaScripts\Plugins\MultiCompany\Lib\PluginState;
use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\Cache;
use FacturaScripts\Core\Session;
use Twig\TwigFunction;

/**
 * Plugin lifecycle and runtime wiring.
 */
class Init extends InitClass
{
    /** @var bool */
    private static $guardsLoaded = false;

    /** @var bool */
    private static $initialized = false;

    public function init(): void
    {
        if (false === self::$initialized) {
            self::$initialized = true;
            $this->loadExtensions();
            $this->loadModelGuards();
            $this->registerTwigFunctions();
        }

        $this->ensurePluginTables();
        (new CompanyGate())->handle();
    }

    public function update(): void
    {
        PluginState::reset();

        // the empresas table gained new columns: drop the cached schema and data source
        Cache::delete('model-fields-Empresa');
        Cache::delete('model-Empresa-list');

        $this->ensurePluginTables();
        if (false === PluginState::isInstalled()) {
            return;
        }

        // idempotent backfill: assignments created by earlier versions may lack the timestamp
        $dataBase = new DataBase();
        $dataBase->exec(
            'UPDATE multicompany_user_company SET created_at = CURRENT_TIMESTAMP WHERE created_at IS NULL'
        );
    }

    public function uninstall(): void
    {
        // Data is intentionally preserved: removing the plugin must not destroy
        // company assignments or branding. See README and docs/security.md.
    }

    /**
     * Creates the plugin table on first use. Until it exists the gate is
     * disabled, so this must run before the gate on every request.
     */
    private function ensurePluginTables(): void
    {
        if (PluginState::isInstalled()) {
            return;
        }

        try {
            $class = '\\FacturaScripts\\Dinamic\\Model\\MultiCompanyUserCompany';
            if (class_exists($class)) {
                new $class();
            }
        } catch (\Throwable $exception) {
            // database not ready yet: the gate stays disabled until it is
        }

        PluginState::reset();
    }

    private function loadExtensions(): void
    {
        $this->loadExtension(new EditControllerExtension());
        $this->loadExtension(new ListControllerExtension());
        $this->loadExtension(new EditUserExtension());
        $this->loadExtension(new EditEmpresaExtension());
        $this->loadExtension(new EmpresaExtension());
    }

    private function loadModelGuards(): void
    {
        if (self::$guardsLoaded) {
            return;
        }

        $folder = Tools::folder('Dinamic', 'Model');
        if (false === is_dir($folder)) {
            return;
        }

        self::$guardsLoaded = true;
        $guard = new CompanyWriteGuard();
        foreach (Tools::folderScan($folder, false) as $file) {
            if ('.php' !== substr($file, -4)) {
                continue;
            }

            $class = '\\FacturaScripts\\Dinamic\\Model\\' . substr($file, 0, -4);
            if (
                false === class_exists($class)
                || false === is_subclass_of($class, \FacturaScripts\Core\Template\ModelClass::class)
            ) {
                continue;
            }

            $class::addExtension($guard);
        }

        // document conversion copies lines from the source document
        if (class_exists('\\FacturaScripts\\Core\\Lib\\BusinessDocumentGenerator')) {
            \FacturaScripts\Core\Lib\BusinessDocumentGenerator::addExtension(new DocumentConversionGuard());
        }
    }

    private function registerTwigFunctions(): void
    {
        Html::addFunction(new TwigFunction('multicompany_branding', static function () {
            return CompanyBranding::current()->toArray();
        }));

        Html::addFunction(new TwigFunction('multicompany_companies', static function () {
            return CompanyCatalog::forUser(Session::user());
        }));
    }
}
