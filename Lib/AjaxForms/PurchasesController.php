<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Adapted from FacturaScripts AjaxForms, Copyright (C) 2021-2026 Carlos Garcia Gomez <carlos@facturascripts.com>
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib\AjaxForms;

use FacturaScripts\Core\Lib\AjaxForms\PurchasesController as CorePurchasesController;
use FacturaScripts\Core\Lib\AjaxForms\PurchasesFooterHTML;
use FacturaScripts\Core\Lib\AjaxForms\PurchasesHeaderHTML;
use FacturaScripts\Core\Lib\AjaxForms\PurchasesLineHTML;
use FacturaScripts\Core\Model\Base\PurchaseDocument;
use FacturaScripts\Core\Model\CodeModel;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Lib\AjaxForms\PurchasesModalHTML;
use FacturaScripts\Dinamic\Model\Proveedor;
use FacturaScripts\Dinamic\Model\Variante;
use FacturaScripts\Plugins\MultiCompany\Lib\Catalog;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;

/** Official controllers reference the core modal directly until upstream PR 2113. */
abstract class PurchasesController extends CorePurchasesController
{
    public function renderPurchasesForm(PurchaseDocument $model, array $lines): string
    {
        $url = empty($model->id()) ? $this->url() : $model->url();
        return '<div id="purchasesFormHeader">' . PurchasesHeaderHTML::render($model) . '</div>'
            . '<div id="purchasesFormLines">' . PurchasesLineHTML::render($lines, $model) . '</div>'
            . '<div id="purchasesFormFooter">' . PurchasesFooterHTML::render($model) . '</div>'
            . PurchasesModalHTML::render($model, $url);
    }

    protected function findSupplierListAction(): bool
    {
        return Proveedor::inCatalogDialog(fn () => parent::findSupplierListAction());
    }

    protected function findProductAction(): bool
    {
        $this->setTemplate(false);
        $model = $this->getModel();
        $data = json_decode((string)$this->request->input('data'), true) ?? [];
        PurchasesHeaderHTML::apply($model, $data);
        PurchasesFooterHTML::apply($model, $data);
        PurchasesModalHTML::apply($model, $data);
        $this->response->json(PurchasesModalHTML::productResponse());
        return false;
    }

    protected function autocompleteSupplierReference(string $query, string $codproveedor): array
    {
        $company = CompanyContext::companyId();
        if (null === $company) {
            return parent::autocompleteSupplierReference($query, $codproveedor);
        }
        $term = Tools::noHtml(mb_strtolower(trim($query), 'UTF8'));
        if ('' === $term) {
            return [];
        }

        $where = [
            Catalog::condition('idproducto', $company, 'v.'),
            Catalog::condition('codproveedor', $company, 'pp.'),
            Where::like('LOWER(pp.refproveedor)', $term),
            Where::eq('p.bloqueado', false),
            Where::eq('p.secompra', true),
        ];
        if ('' !== $codproveedor) {
            $where[] = Where::eq('pp.codproveedor', $codproveedor);
        }
        $sql = 'SELECT DISTINCT pp.referencia, pp.refproveedor, p.descripcion,'
            . ' v.idatributovalor1, v.idatributovalor2, v.idatributovalor3, v.idatributovalor4'
            . ' FROM productosprov pp INNER JOIN variantes v ON v.referencia = pp.referencia'
            . ' INNER JOIN productos p ON p.idproducto = v.idproducto'
            . Where::multiSqlLegacy($where) . ' ORDER BY pp.refproveedor ASC';
        $list = [];
        foreach ($this->dataBase->selectLimit($sql, CodeModel::getLimit()) as $row) {
            $key = Tools::fixHtml($row['referencia']);
            if (isset($list[$key])) {
                continue;
            }

            $attributes = (new Variante($row))->description(true);
            $text = $row['descripcion'] . ($attributes ? "\n" . $attributes : '');
            $list[$key] = ['key' => $key, 'value' => Tools::fixHtml($text)];
            if ($row['refproveedor'] !== $row['referencia']) {
                $list[$key]['refproveedor'] = Tools::fixHtml($row['refproveedor']);
            }
        }
        return $list;
    }
}
