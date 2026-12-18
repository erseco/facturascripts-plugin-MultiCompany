<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Adapted from FacturaScripts AjaxForms, Copyright (C) 2021-2026 Carlos Garcia Gomez <carlos@facturascripts.com>
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib\AjaxForms;

use FacturaScripts\Core\Lib\AjaxForms\SalesController as CoreSalesController;
use FacturaScripts\Core\Lib\AjaxForms\SalesFooterHTML;
use FacturaScripts\Core\Lib\AjaxForms\SalesHeaderHTML;
use FacturaScripts\Core\Lib\AjaxForms\SalesLineHTML;
use FacturaScripts\Core\Model\Base\SalesDocument;
use FacturaScripts\Dinamic\Lib\AjaxForms\SalesModalHTML;
use FacturaScripts\Dinamic\Model\Cliente;

/** Official controllers reference the core modal directly until upstream PR 2113. */
abstract class SalesController extends CoreSalesController
{
    public function renderSalesForm(SalesDocument $model, array $lines): string
    {
        $url = empty($model->id()) ? $this->url() : $model->url();
        return '<div id="salesFormHeader">' . SalesHeaderHTML::render($model) . '</div>'
            . '<div id="salesFormLines">' . SalesLineHTML::render($lines, $model) . '</div>'
            . '<div id="salesFormFooter">' . SalesFooterHTML::render($model) . '</div>'
            . SalesModalHTML::render($model, $url);
    }

    protected function findCustomerListAction(): bool
    {
        $this->setTemplate(false);
        $query = (string)$this->request->queryOrInput('query', '');
        $html = Cliente::inCatalogDialog(static fn () => SalesModalHTML::renderCustomerList($query));
        $this->response->json(['html' => $html]);
        return false;
    }

    protected function findProductAction(): bool
    {
        $this->setTemplate(false);
        $model = $this->getModel();
        $data = json_decode((string)$this->request->input('data'), true) ?? [];
        SalesHeaderHTML::apply($model, $data);
        SalesFooterHTML::apply($model, $data);
        SalesModalHTML::apply($model, $data);
        $this->response->json(SalesModalHTML::productResponse());
        return false;
    }
}
