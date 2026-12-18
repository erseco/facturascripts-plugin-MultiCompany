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
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyFormBinding;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyScope;

/**
 * Generic extension applied to every Edit* controller.
 */
class EditController
{
    public function execPreviousAction(): Closure
    {
        return function ($action) {
            if (in_array($action, ['mc-link', 'mc-unlink'], true)) {
                $model = $this->activeTab()->model;
                $code = $this->request->input('code');
                if (
                    !$this->request->isMethod('POST') || !$this->permissions->allowUpdate
                    || !$this->validateFormToken() || !CompanyScope::isEnabled()
                    || $this->request->input(CompanyFormBinding::FIELD) !== (string)CompanyContext::companyId()
                    || $this->active !== $this->mainTabName() || null === $model
                    || !isset(Catalog::KEYS[$model->modelClassName()]) || !is_string($code)
                    || !$model->load($code) || !$this->checkOwnerData($model)
                ) {
                    throw new KernelException('AccessDenied', Tools::trans('multicompany-access-denied'));
                }

                if (!Catalog::assign($model, 'mc-link' === $action)) {
                    Tools::log()->error('multicompany-catalog-error');
                } else {
                    Tools::log()->notice('mc-link' === $action ? 'multicompany-linked' : 'multicompany-unlinked');
                    $this->redirect($model->url());
                    return false;
                }
            }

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
                unset($this->views['docfiles']);
            }
            CompanyScope::prepareViews($this->views, (string)$this->request->inputOrQuery('activetab', ''));
            $this->title .= CompanyScope::sharedDataLabel($this->views);
        };
    }

    public function loadData(): Closure
    {
        return function ($viewName, $view) {
            CompanyScope::applyToView($view);
            if (
                $viewName === $this->mainTabName() && CompanyScope::isEnabled() && null !== $view->model
                && isset(Catalog::KEYS[CompanyScope::modelName($view->model)]) && $view->model->exists()
                && $this->permissions->allowUpdate
            ) {
                $linked = Catalog::contains($view->model);
                $view->addButton([
                    'action' => $linked ? 'mc-unlink' : 'mc-link',
                    'color' => $linked ? 'warning' : 'primary',
                    'icon' => $linked ? 'fa-solid fa-link-slash' : 'fa-solid fa-link',
                    'label' => $linked ? 'multicompany-catalog-unlink' : 'multicompany-catalog-link',
                    'confirm' => true,
                ]);
            }
        };
    }
}
