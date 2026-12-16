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
 * Generic extension applied to every Edit* controller.
 */
class EditController
{
    public function execPreviousAction(): Closure
    {
        return function ($action) {
            if (false === $this->user->admin && in_array($this->getClassName(), ['EditAttachedFile'], true)) {
                throw new KernelException('AccessDenied', Tools::trans('multicompany-file-library-restricted'));
            }

            // the global file library can expose files of other companies
            $libraryActions = ['widget-library-search', 'widget-library-upload'];
            if (false === $this->user->admin && in_array($action, $libraryActions, true)) {
                $this->setTemplate(false);
                $this->response->json(['records' => 0, 'html' => '']);
                return false;
            }

            return true;
        };
    }

    public function createViews(): Closure
    {
        return function () {
            if (!$this->user->admin) {
                unset($this->views['docfiles'], $this->views['ListLogMessage']);
            }
            CompanyScope::prepareViews($this->views, (string)$this->request->inputOrQuery('activetab', ''));
            $this->title .= CompanyScope::sharedDataLabel($this->views);
        };
    }

    public function loadData(): Closure
    {
        return function ($viewName, $view) {
            CompanyScope::applyToView($view);
        };
    }
}
