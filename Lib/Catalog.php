<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\DbQuery;
use FacturaScripts\Core\Template\ModelClass;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Stock;

/** A link controls daily visibility, never the ownership of a shared record. */
final class Catalog
{
    public const KEYS = ['Cliente' => 'codcliente', 'Proveedor' => 'codproveedor', 'Producto' => 'idproducto'];
    public const TABLE = 'multicompany_catalog';

    public static function assign(ModelClass $record, bool $enabled): bool
    {
        $company = CompanyContext::companyId();
        $key = self::KEYS[$record->modelClassName()] ?? null;
        if (null === $company || null === $key || null === $record->id() || '' === $record->id()) {
            return false;
        }

        $links = DbQuery::table(self::TABLE)->whereEq('idempresa', $company)->whereEq($key, $record->id());
        if (!$enabled) {
            return $links->delete();
        }

        return $links->count() > 0
            || DbQuery::table(self::TABLE)->insert(['idempresa' => $company, $key => $record->id()]);
    }

    /** Native cascades and Producto::test() can remove stock without calling Stock::delete(). */
    public static function canRemoveStock(Where $filter): bool
    {
        $company = CompanyContext::companyId();
        if (null === $company) {
            return true;
        }

        $other = Where::notIn('codalmacen', OwnershipRegistry::warehouseSubquery($company));
        if (0 === Stock::count([$filter, $other])) {
            return true;
        }

        Tools::log()->warning('multicompany-catalog-stock');
        return false;
    }

    public static function contains(ModelClass $record): bool
    {
        $key = self::KEYS[$record->modelClassName()] ?? null;
        $company = CompanyContext::companyId();
        return null !== $company && null !== $key && null !== $record->id()
            && DbQuery::table(self::TABLE)->whereEq('idempresa', $company)->whereEq($key, $record->id())->count() > 0;
    }

    /** Filter before pagination, counting and export. Only native keys may enter the subquery. */
    public static function condition(string $key, int $company, string $prefix = ''): Where
    {
        if (!in_array($key, self::KEYS, true)) {
            throw new \InvalidArgumentException('Unknown catalog key');
        }

        $sql = 'SELECT ' . $key . ' FROM ' . self::TABLE . ' WHERE idempresa = ' . $company
            . ' AND ' . $key . ' IS NOT NULL';
        return Where::in($prefix . $key, $sql);
    }
}
