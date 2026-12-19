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

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\Cache;
use FacturaScripts\Core\DbUpdater;
use FacturaScripts\Core\Html;
use FacturaScripts\Core\Session;
use FacturaScripts\Core\Template\InitClass;
use FacturaScripts\Core\Tools;
use FacturaScripts\Plugins\MultiCompany\Extension\Controller\EditController as EditControllerExtension;
use FacturaScripts\Plugins\MultiCompany\Extension\Controller\EditEmpresa as EditEmpresaExtension;
use FacturaScripts\Plugins\MultiCompany\Extension\Controller\EditUser as EditUserExtension;
use FacturaScripts\Plugins\MultiCompany\Extension\Controller\ListController as ListControllerExtension;
use FacturaScripts\Plugins\MultiCompany\Extension\Model\Empresa as EmpresaExtension;
use FacturaScripts\Plugins\MultiCompany\Lib\Catalog;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyBranding;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyCatalog;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyFormBinding;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyGate;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanySwitchForm;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyWriteGuard;
use FacturaScripts\Plugins\MultiCompany\Lib\ControllerPolicy;
use FacturaScripts\Plugins\MultiCompany\Lib\DemoData;
use FacturaScripts\Plugins\MultiCompany\Lib\DocumentConversionGuard;
use FacturaScripts\Plugins\MultiCompany\Lib\OwnershipRegistry;
use FacturaScripts\Plugins\MultiCompany\Lib\PluginDeclarations;
use FacturaScripts\Plugins\MultiCompany\Lib\PluginState;
use FacturaScripts\Plugins\MultiCompany\Lib\SecurityMigration;
use Twig\TwigFunction;

/**
 * Plugin lifecycle and runtime wiring.
 */
class Init extends InitClass
{
    /** @var bool */
    private static $initialized = false;

    public function init(): void
    {
        if (false === self::$initialized) {
            // Old installations stored the signing key under the document root.
            $legacy = Tools::folder('MyFiles', 'multicompany.secret');
            if (is_file($legacy) && !@unlink($legacy) && is_file($legacy)) {
                throw new \RuntimeException('multicompany-remove-legacy-secret');
            }
            self::$initialized = true;
            $this->loadExtensions();
            $this->loadModelGuards();
            $this->registerTwigFunctions();
            // demo-only controllers, absent from production packages
            if (class_exists(DemoData::class)) {
                ControllerPolicy::register('DemoLogin', ControllerPolicy::PUBLIC);
                ControllerPolicy::register('MultiCompanyDemo', ControllerPolicy::ADMIN);
            }
        }

        $this->ensurePluginTables();
        $this->migrateLegacySecret();
        (new CompanyGate())->handle();
    }

    public function update(): void
    {
        PluginState::reset();

        // the empresas table gained new columns: drop the cached schema and data source
        Cache::delete('model-fields-Empresa');
        Cache::delete('model-Empresa-list');

        $this->ensurePluginTables();
        $this->migrateLegacySecret();
        if (false === PluginState::isInstalled()) {
            return;
        }

        // a declaration that cannot be trusted is ignored: tell the administrator why
        foreach (PluginDeclarations::report() as $plugin => $problems) {
            foreach ($problems as $problem) {
                Tools::log()->warning('multicompany-invalid-declaration', [
                    '%plugin%' => $plugin,
                    '%problem%' => $problem,
                ]);
            }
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
                // Create the referenced tables first, including on an empty installation.
                // Native inserts create contacts and variants inside the catalog transaction.
                new \FacturaScripts\Dinamic\Model\Contacto();
                new \FacturaScripts\Dinamic\Model\Stock();
                if (!DbUpdater::createOrUpdateTable(Catalog::TABLE)) {
                    PluginState::markError('multicompany-catalog-error');
                    return;
                }
            }
        } catch (\Throwable $exception) {
            // do not hide the failure: the gate will fail closed below
            Tools::log()->critical('multicompany-table-init-failed');
        }

        PluginState::reset();
    }

    private function migrateLegacySecret(): void
    {
        try {
            SecurityMigration::run();
        } catch (\Throwable $exception) {
            Tools::log()->critical('multicompany-legacy-secret-migration-failed');
            PluginState::markError();
        }
    }

    private function loadExtensions(): void
    {
        $this->loadExtension(new EditControllerExtension());
        $this->loadExtension(new ListControllerExtension());
        $this->loadExtension(new EditUserExtension());
        $this->loadExtension(new EditEmpresaExtension());
        $this->loadExtension(new EmpresaExtension());

        // document and accounting-entry forms remember the company they were opened in
        $binding = new CompanyFormBinding();
        \FacturaScripts\Core\Lib\AjaxForms\SalesHeaderHTML::addMod($binding);
        \FacturaScripts\Core\Lib\AjaxForms\PurchasesHeaderHTML::addMod($binding);
        \FacturaScripts\Core\Lib\AjaxForms\AccountingHeaderHTML::addMod($binding);
    }

    private function loadModelGuards(): void
    {
        $guard = new CompanyWriteGuard();
        foreach (OwnershipRegistry::guardedModels() as $modelName) {
            $class = '\\FacturaScripts\\Dinamic\\Model\\' . $modelName;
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
        Html::addFunction(new TwigFunction('multicompany_switch_token', [new CompanySwitchForm(), 'token']));

        Html::addFunction(new TwigFunction('multicompany_branding', static function () {
            return CompanyBranding::current()->toArray();
        }));

        Html::addFunction(new TwigFunction('multicompany_companies', static function () {
            return CompanyCatalog::forUser(Session::user());
        }));
    }
}
