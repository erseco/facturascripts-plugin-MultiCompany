<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Controller;

use FacturaScripts\Core\Base\Controller;
use FacturaScripts\Core\Tools;
use FacturaScripts\Dinamic\Model\MultiCompanyDemoRecord;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyGate;
use FacturaScripts\Plugins\MultiCompany\Lib\ControllerAccessTrait;
use FacturaScripts\Plugins\MultiCompany\Lib\DemoData;

/**
 * Explicit demo-data initializer for the FacturaScripts Playground.
 *
 * The Playground blueprint cannot create companies or users, so the demo data
 * is created only after an administrator opens this page and confirms it.
 */
class MultiCompanyDemo extends Controller
{
    use ControllerAccessTrait;

    /** @var bool */
    public $error = false;

    /** @var string[] */
    public $messages = [];

    public function getPageData(): array
    {
        return [
            'name' => 'MultiCompanyDemo',
            'title' => 'multicompany-demo',
            'icon' => 'fa-solid fa-flask',
            'menu' => 'admin',
            'submenu' => null,
            'showonmenu' => false,
            'ordernum' => 100,
        ];
    }

    public function privateCore(&$response, $user, $permissions): void
    {
        $this->prepareCore($response, $user, $permissions);

        if (false === $user->admin || false === (bool)Tools::settings('MultiCompany', 'demo_enabled', false)) {
            $this->setTemplate(false);
            header('Location: ' . CompanyGate::url('MultiCompanyHome'));
            return;
        }

        $autorun = '1' === (string)$this->request->queryOrInput('autorun', '');
        if ($autorun && 'GET' === strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'))) {
            if (MultiCompanyDemoRecord::count() > 0) {
                header('Location: ' . CompanyGate::url('SelectCompany'));
                exit;
            }
            $this->installDemo();
            return;
        }

        if ('install' === $this->request->inputOrQuery('action', '') && $this->validateFormToken()) {
            $this->installDemo();
        }
    }

    private function installDemo(): void
    {
        try {
            $this->messages = CompanyContext::withoutContext(static function () {
                return DemoData::install();
            });
            Tools::log()->notice('multicompany-demo-ready');

            // the demo changes companies: require a fresh selection afterwards
            CompanyContext::clearCookie($this->request->isSecure());

            header('Location: ' . CompanyGate::url('SelectCompany'));
            exit;
        } catch (\Throwable $exception) {
            $this->error = true;
            Tools::log()->error('multicompany-demo-failed');
        }
    }
}
