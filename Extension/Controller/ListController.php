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
            foreach ($this->views as $view) {
                CompanyScope::prepareView($view);
            }

            if ($this->user->admin) {
                return;
            }

            // These native lists show company-global aggregates
            switch ($this->getClassName()) {
                case 'ListCliente':
                    foreach ($this->views as $view) {
                        $view->disableColumn('current-risk');
                        unset($view->filters['riesgoalcanzado']);
                        foreach ($view->orderOptions as $key => $option) {
                            if (in_array('riesgoalcanzado', $option['fields'], true)) {
                                unset($view->orderOptions[$key]);
                            }
                        }
                    }
                    break;

                case 'ListProducto':
                    foreach ($this->views as $view) {
                        $view->disableColumn('stock');
                    }
                    break;
            }
        };
    }

    public function loadData(): Closure
    {
        return function ($viewName, $view) {
            CompanyScope::applyToView($view);
        };
    }
}
