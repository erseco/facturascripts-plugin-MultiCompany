<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Extension\Controller;

use Closure;
use FacturaScripts\Core\Tools;
use FacturaScripts\Dinamic\Model\Empresa;

/**
 * Branding section on the native company edit page.
 */
class EditEmpresa
{
    public function createViews(): Closure
    {
        return function () {
            $route = Tools::config('route', '');
            \FacturaScripts\Dinamic\Lib\AssetManager::addCss($route . '/Plugins/MultiCompany/Assets/CSS/Branding.css');
            \FacturaScripts\Dinamic\Lib\AssetManager::addJs($route . '/Plugins/MultiCompany/Assets/JS/Branding.js');
        };
    }

    public function execPreviousAction(): Closure
    {
        return function ($action) {
            if ('reset-multicompany-branding' !== $action) {
                return true;
            }

            if (false === $this->user->admin) {
                Tools::log()->warning('not-allowed-modify');
                return true;
            }

            $company = new Empresa();
            if (false === $company->load((string)$this->request->queryOrInput('code', ''))) {
                Tools::log()->warning('record-not-found');
                return true;
            }

            $company->mc_color = null;
            $company->mc_idlogo = null;
            $company->mc_label = null;
            $company->mc_display_name = null;
            if ($company->save()) {
                Tools::log()->notice('multicompany-branding-reset');
                $this->redirect($company->url() . '&action=save-ok');
            } else {
                Tools::log()->warning('record-save-error');
            }

            return true;
        };
    }
}
