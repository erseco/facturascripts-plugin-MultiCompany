<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Controller;

use FacturaScripts\Core\Base\Controller;
use FacturaScripts\Core\Tools;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyAccessManager;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyCatalog;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyGate;
use FacturaScripts\Plugins\MultiCompany\Lib\ControllerAccessTrait;
use FacturaScripts\Plugins\MultiCompany\Lib\SafeRedirect;
use FacturaScripts\Plugins\MultiCompany\Lib\SelectionToken;

/**
 * Forced company selection screen.
 */
class SelectCompany extends Controller
{
    use ControllerAccessTrait;

    /** @var bool */
    public $canManageCompanies = false;

    /** @var array */
    public $companies = [];

    /** @var array */
    public $demoAccounts = [];

    /** @var string */
    public $demoLoginUrl = '';

    /** @var bool */
    public $hasCompanies = false;

    /** @var bool */
    public $isAdmin = false;

    /** @var string */
    public $demoUrl = '';

    /** @var string */
    public $logoutUrl = '';

    /** @var string */
    public $redirect = '';

    /** @var int|null */
    public $selectedCompany;

    /** @var array|null company the user is asked to switch to, to open a record of it */
    public $switchCompany;

    /** @var array|null company the user is currently working in */
    public $currentCompany;

    /** @var string list of the record the user was opening, when there is one */
    public $listUrl = '';

    /** @var string */
    public $warning = '';

    public function getPageData(): array
    {
        return [
            'name' => 'SelectCompany',
            'title' => 'select-company',
            'icon' => 'fa-solid fa-building',
            'menu' => 'admin',
            'submenu' => null,
            'showonmenu' => false,
            'ordernum' => 100,
        ];
    }

    public function privateCore(&$response, $user, $permissions)
    {
        $this->prepareCore($response, $user, $permissions);

        if ('select' === $this->request->inputOrQuery('action', '')) {
            $this->selectAction();
        }

        $this->isAdmin = (bool)$user->admin;
        $this->canManageCompanies = (bool)$user->admin;
        $this->companies = CompanyCatalog::forUser($user);
        $this->hasCompanies = !empty($this->companies);
        $this->selectedCompany = CompanyContext::companyId();
        $this->warning = (string)$this->request->query('warning', '');
        $this->redirect = SafeRedirect::sanitize(
            (string)$this->request->query('redirect', ''),
            static function (string $controller) use ($user): bool {
                return $user->admin || CompanyGate::isControllerAllowedForRestricted($controller);
            }
        );
        $this->prepareSwitch((int)$this->request->query('switch-to', 0));
        $this->logoutUrl = CompanyGate::url('login') . '?action=logout&multireqtoken='
            . $this->multiRequestProtection->newToken();

        $demoModel = '\\FacturaScripts\\Dinamic\\Model\\MultiCompanyDemoRecord';
        $demoData = '\\FacturaScripts\\Plugins\\MultiCompany\\Lib\\DemoData';
        $demoEnabled = (bool)Tools::settings('MultiCompany', 'demo_enabled', false)
            && class_exists($demoData)
            && class_exists($demoModel);

        if ($demoEnabled) {
            $this->demoAccounts = $demoData::accounts();
            $this->demoLoginUrl = CompanyGate::url('DemoLogin');

            // first visit of the Playground: provision the demo automatically
            if (
                $user->admin
                && 'GET' === strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'))
                && '' === (string)$this->request->inputOrQuery('action', '')
                && 0 === $demoModel::count()
                && class_exists('\\FacturaScripts\\Plugins\\MultiCompany\\Controller\\MultiCompanyDemo')
            ) {
                header('Location: ' . CompanyGate::url('MultiCompanyDemo') . '?autorun=1');
                exit;
            }
        }

        if (
            $user->admin
            && $demoEnabled
            && class_exists('\\FacturaScripts\\Plugins\\MultiCompany\\Controller\\MultiCompanyDemo')
        ) {
            $this->demoUrl = CompanyGate::url('MultiCompanyDemo');
        }
    }

    public function publicCore(&$response)
    {
        parent::publicCore($response);
        $response->header('Location', CompanyGate::url('login'));
        $this->setTemplate(false);
    }

    /** Asks to switch to an assigned company: the gate sends here a record of that company. */
    private function prepareSwitch(int $companyId): void
    {
        foreach ($this->companies as $company) {
            if ((int)$company['companyId'] === $this->selectedCompany) {
                $this->currentCompany = $company;
            } elseif ((int)$company['companyId'] === $companyId) {
                $this->switchCompany = $company;
            }
        }
        if (null === $this->switchCompany || null === $this->currentCompany) {
            $this->switchCompany = null;
            return;
        }

        $controller = SafeRedirect::controllerFromPath($this->redirect);
        $list = 'List' . substr($controller, 4);
        if (
            str_starts_with($controller, 'Edit')
            && ($this->user->admin || CompanyGate::isControllerAllowedForRestricted($list))
            && class_exists('\\FacturaScripts\\Dinamic\\Controller\\' . $list)
        ) {
            $this->listUrl = CompanyGate::url($list);
        }
    }

    private function selectAction(): void
    {
        if (false === $this->validateFormToken()) {
            return;
        }

        $companyId = (int)$this->request->input('idempresa', 0);
        if (false === CompanyAccessManager::canAccess($this->user, $companyId)) {
            Tools::log()->warning('multicompany-company-not-allowed');
            return;
        }

        $token = SelectionToken::create($companyId, (string)$this->user->nick, (string)$this->user->logkey);
        CompanyContext::storeToken($token, $this->request->isSecure());
        $selection = SelectionToken::validate($token, (string)$this->user->nick, (string)$this->user->logkey);
        CompanyContext::select(
            $companyId,
            (string)$this->user->nick,
            (bool)$this->user->admin,
            $selection['generation'] ?? ''
        );

        if ($this->request->input('switch', '') === '1') {
            header('Location: ' . CompanyGate::url('MultiCompanyHome'));
            exit;
        }

        $target = SafeRedirect::sanitize(
            (string)$this->request->input('redirect', ''),
            function (string $controller): bool {
                return $this->user->admin || CompanyGate::isControllerAllowedForRestricted($controller);
            }
        );

        header('Location: ' . CompanyGate::url(ltrim($target, '/')));
        exit;
    }
}
