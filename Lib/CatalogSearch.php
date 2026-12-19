<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

trait CatalogSearch
{
    private static bool $catalogDialog = false;

    /** Native dialogs call all() directly. Keep other calls, including duplicate checks, global. */
    public static function inCatalogDialog(callable $render)
    {
        $previous = self::$catalogDialog;
        self::$catalogDialog = true;
        try {
            return $render();
        } finally {
            self::$catalogDialog = $previous;
        }
    }

    public static function all(array $where = [], array $order = [], int $offset = 0, int $limit = 0): array
    {
        if (self::$catalogDialog && null !== ($company = CompanyContext::companyId())) {
            $where[] = Catalog::condition(static::primaryColumn(), $company);
        }
        return parent::all($where, $order, $offset, $limit);
    }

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
