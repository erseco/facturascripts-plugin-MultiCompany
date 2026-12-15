<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Extension\Controller;

use Closure;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\MultiCompanyUserCompany;
use FacturaScripts\Dinamic\Model\User;
use FacturaScripts\Plugins\MultiCompany\Lib\PluginState;

/**
 * Company assignment tab on the native user edit page.
 */
class EditUser
{
    public function createViews(): Closure
    {
        return function () {
            if (false === $this->user->admin || false === PluginState::isInstalled()) {
                return;
            }

            $this->addEditListView(
                'ListMultiCompanyUserCompanySub',
                'MultiCompanyUserCompany',
                'companies',
                'fa-solid fa-building'
            )
                ->setInLine(true)
                ->setSettings('btnPrint', false);

            // the new-row form has no nick column: prefill it from the page being edited
            $this->tab('ListMultiCompanyUserCompanySub')->model->nick =
                (string)$this->request->queryOrInput('code', '');
        };
    }

    public function execPreviousAction(): Closure
    {
        return function ($action) {
            if ('assign-all-companies' !== $action) {
                return true;
            }

            if (false === $this->user->admin) {
                Tools::log()->warning('multicompany-not-allowed-manage-assignments');
                return true;
            }

            $nick = (string)$this->request->queryOrInput('code', '');
            $user = new User();
            if (false === $user->load($nick)) {
                Tools::log()->warning('multicompany-assignment-unknown-user');
                return true;
            }

            $count = 0;
            foreach (Empresa::all([], ['nombrecorto' => 'ASC']) as $company) {
                $exists = MultiCompanyUserCompany::count([
                    Where::eq('nick', $nick),
                    Where::eq('idempresa', $company->idempresa),
                ]);
                if ($exists > 0) {
                    continue;
                }

                $assignment = new MultiCompanyUserCompany();
                $assignment->nick = $nick;
                $assignment->idempresa = $company->idempresa;
                if ($assignment->save()) {
                    $count++;
                }
            }

            Tools::log()->notice('multicompany-assignments-updated', ['%count%' => $count]);
            return true;
        };
    }

    public function loadData(): Closure
    {
        return function ($viewName, $view) {
            if ('ListMultiCompanyUserCompanySub' !== $viewName) {
                return;
            }

            $nick = (string)$this->getViewModelValue($this->getMainViewName(), 'nick');
            if ('' === $nick) {
                return;
            }

            $view->loadData('', [Where::eq('nick', $nick)]);
            $view->model->nick = $nick;
        };
    }
}
