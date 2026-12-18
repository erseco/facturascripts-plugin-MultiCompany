<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Adapted from FacturaScripts AjaxForms, Copyright (C) 2021-2026 Carlos Garcia Gomez <carlos@facturascripts.com>
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib\AjaxForms;

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Familia;
use FacturaScripts\Plugins\MultiCompany\Lib\Catalog;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;

/** Native AjaxForms renders the rows, but its SQL has no filter hook in 2026.7–2026.91. */
trait CatalogProducts
{
    public static function productResponse(): array
    {
        return [
            'header' => '', 'lines' => '', 'linesMap' => [], 'footer' => '',
            'products' => static::renderProductList(),
            'messages' => Tools::log()::read('master', ['critical', 'error', 'info', 'notice', 'warning']),
        ];
    }

    protected static function getProducts(): array
    {
        $company = CompanyContext::companyId();
        if (null === $company) {
            return parent::getProducts();
        }

        $db = new DataBase();
        $db->connect();
        $columns = $join = '';
        $where = [
            Catalog::condition('idproducto', $company, 'v.'),
            Where::eq(self::PURCHASE ? 'p.secompra' : 'p.sevende', true),
            Where::eq('p.bloqueado', false),
        ];
        if (self::PURCHASE) {
            $columns = ', pp.refproveedor, pp.neto';
            $join = ' LEFT JOIN productosprov pp ON pp.referencia = v.referencia'
                . ' AND pp.codproveedor = ' . $db->var2str(self::$codproveedor)
                . ' AND pp.coddivisa = ' . $db->var2str(self::$coddivisa);
            if (self::$comprado) {
                $where[] = Where::eq('pp.codproveedor', self::$codproveedor);
            }
        } elseif (self::$vendido) {
            // A shared customer can have a different last price in each company.
            $history = ' FROM lineasfacturascli l INNER JOIN facturascli f ON f.idfactura = l.idfactura'
                . ' WHERE f.idempresa = ' . $company . ' AND f.codcliente = ' . $db->var2str(self::$codcliente);
            $where[] = Where::in('v.referencia', 'SELECT l.referencia' . $history);
            $columns = ', (SELECT l.pvpunitario' . $history . ' AND l.referencia = v.referencia'
                . ' ORDER BY f.fecha DESC, f.hora DESC, f.idfactura DESC, l.idlinea DESC LIMIT 1) AS ultimo_precio';
        }

        if (self::$codfabricante) {
            $where[] = Where::eq('p.codfabricante', self::$codfabricante);
        }
        if (self::$codfamilia) {
            $families = [self::$codfamilia];
            foreach (Familia::find(self::$codfamilia)?->getSubfamilias() ?? [] as $family) {
                $families[] = $family->codfamilia;
            }
            $where[] = Where::in('p.codfamilia', $families);
        }
        $order = match (self::$orden) {
            'desc_asc' => 'p.descripcion ASC',
            'price_desc' => 'v.precio DESC',
            'stock_desc' => 'disponible DESC',
            default => 'v.referencia ASC',
        };

        // Column order is significant: the variant overrides the product's price, reference and stock.
        return $db->selectLimit('SELECT p.*, v.*' . $columns . ', COALESCE(s.disponible, 0) AS disponible'
            . ' FROM variantes v INNER JOIN productos p ON p.idproducto = v.idproducto'
            . ' LEFT JOIN stocks s ON s.referencia = v.referencia AND s.codalmacen = ' . $db->var2str(self::$codalmacen)
            . ' AND s.codalmacen IN (SELECT codalmacen FROM almacenes WHERE idempresa = ' . $company . ')'
            . $join . Where::multiSqlLegacy($where) . self::searchCondition() . ' ORDER BY ' . $order);
    }

    private static function searchCondition(): string
    {
        $words = preg_split('/\s+/', (string)self::$query, -1, PREG_SPLIT_NO_EMPTY);
        if (!$words) {
            return '';
        }

        $options = [Where::like('LOWER(v.referencia)', self::$query)];
        if (self::PURCHASE) {
            $options[] = Where::orLike('LOWER(pp.refproveedor)', self::$query);
        }
        if (count($words) === 1) {
            $options[] = Where::orEq('LOWER(v.codbarras)', self::$query);
        }
        $filters = [];
        foreach ($words as $word) {
            // Native attribute search was added after 2026.7.
            $filters[] = method_exists(self::class, 'wordFilter') ? static::wordFilter($word)
                : Where::multiSql([Where::like('LOWER(p.descripcion)', $word)]);
        }

        return ' AND (' . Where::multiSql($options) . ' OR (' . implode(' AND ', $filters) . '))';
    }
}
