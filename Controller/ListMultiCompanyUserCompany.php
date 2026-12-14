<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Controller;

use FacturaScripts\Core\Lib\ExtendedController\ListController;

/**
 * Central overview of user-to-company assignments.
 */
class ListMultiCompanyUserCompany extends ListController
{
    public function getPageData(): array
    {
        $data = parent::getPageData();
        $data['menu'] = 'admin';
        $data['title'] = 'user-company-assignments';
        $data['icon'] = 'fa-solid fa-users-gear';

        return $data;
    }

    protected function createViews()
    {
        $this->addView(
            'ListMultiCompanyUserCompany',
            'MultiCompanyUserCompany',
            'user-company-assignments',
            'fa-solid fa-users-gear'
        )
            ->addSearchFields(['nick'])
            ->addOrderBy(['nick'], 'user')
            ->addOrderBy(['idempresa'], 'company')
            ->addFilterSelect('company', 'company', 'idempresa', $this->companyValues());

        $this->setSettings('ListMultiCompanyUserCompany', 'btnNew', true);
        $this->setSettings('ListMultiCompanyUserCompany', 'btnPrint', true);
    }

    protected function loadData($viewName, $view)
    {
        if ('ListMultiCompanyUserCompany' === $viewName) {
            $view->loadData('', [], ['nick' => 'ASC']);
        }
    }

    private function companyValues(): array
    {
        $values = [];
        foreach (\FacturaScripts\Dinamic\Model\Empresa::all([], ['nombrecorto' => 'ASC']) as $company) {
            $values[] = ['value' => $company->idempresa, 'title' => $company->nombrecorto];
        }

        return $values;
    }
}
