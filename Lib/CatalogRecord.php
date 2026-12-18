<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\DbQuery;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;

trait CatalogRecord
{
    public function delete(): bool
    {
        $company = CompanyContext::companyId();
        if (
            null !== $company && null !== $this->id()
            && DbQuery::table(Catalog::TABLE)->whereEq($this->primaryColumn(), $this->id())
                ->whereNotEq('idempresa', $company)->count() > 0
        ) {
            Tools::log()->warning('multicompany-catalog-in-use');
            return false;
        }

        if ('Producto' === $this->modelClassName() && !Catalog::canRemoveStock(Where::eq('idproducto', $this->id()))) {
            return false;
        }

        return parent::delete();
    }

    /** The native insert and its first association must succeed together. */
    protected function saveInsert(): bool
    {
        if (null === CompanyContext::companyId()) {
            return parent::saveInsert();
        }

        $db = self::db();
        $own = !$db->inTransaction();
        if ($own && !$db->beginTransaction()) {
            return false;
        }

        try {
            if (!parent::saveInsert()) {
                return false;
            }
            if (!Catalog::assign($this, true)) {
                Tools::log()->error('multicompany-catalog-error');
                return false;
            }

            return !$own || $db->commit();
        } finally {
            if ($own && $db->inTransaction()) {
                $db->rollback();
            }
        }
    }
}
