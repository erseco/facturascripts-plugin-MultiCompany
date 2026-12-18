<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

trait CatalogSearch
{
    /** AjaxForms calls the native model directly, bypassing Dinamic\CodeModel. */
    public function codeModelSearch(string $query, string $fieldCode = '', array $where = []): array
    {
        $company = CompanyContext::companyId();
        if (null !== $company) {
            $where[] = 'Variante' === $this->modelClassName()
                ? Catalog::condition('idproducto', $company, 'v.')
                : Catalog::condition($this->primaryColumn(), $company);
        }

        return parent::codeModelSearch($query, $fieldCode, $where);
    }
}
