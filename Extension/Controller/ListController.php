<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Extension\Controller;

use Closure;
use FacturaScripts\Core\KernelException;
use FacturaScripts\Core\Tools;
use FacturaScripts\Plugins\MultiCompany\Lib\Catalog;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyScope;

/**
 * Generic extension applied to every List* controller.
 */
class ListController
{
    public function execPreviousAction(): Closure
    {
        return function ($action) {
            if (false === $this->user->admin && in_array($this->getClassName(), ['ListAttachedFile'], true)) {
                throw new KernelException('AccessDenied', Tools::trans('multicompany-file-library-restricted'));
            }

            return true;
        };
    }

    public function createViews(): Closure
    {
        return function () {
            $all = false;
            $name = $this->getClassName();
            if (CompanyScope::isEnabled() && isset(Catalog::KEYS[substr($name, 4)], $this->views[$name])) {
                // A link keeps the opt-in out of the user's saved filters and global search.
                $all = 'all' === $this->request->query('mc_catalog')
                    && 'megasearch' !== $this->request->inputOrQuery('action');
                $this->views[$name]->addButton([
                    'type' => 'link',
                    'color' => $all ? 'primary' : 'light',
                    'action' => $all ? $name : $name . '?mc_catalog=all',
                    'icon' => $all ? 'fa-solid fa-building' : 'fa-solid fa-layer-group',
                    'label' => $all ? 'multicompany-catalog-current' : 'multicompany-catalog-all',
                ]);
                if ($all) {
                    $this->views[$name]->setSettings('btnDelete', false);
                }
            }
            CompanyScope::prepareViews($this->views, (string)$this->request->inputOrQuery('activetab', ''), $all);
            $this->title .= CompanyScope::sharedDataLabel($this->views, $all);
        };
    }

    public function loadData(): Closure
    {
        return function ($viewName, $view) {
            CompanyScope::applyToView($view);
        };
    }
}
