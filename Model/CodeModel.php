<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Model;

use FacturaScripts\Core\DbQuery;
use FacturaScripts\Core\Model\CodeModel as CoreCodeModel;
use FacturaScripts\Core\Session;
use FacturaScripts\Core\Where;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\ControllerPolicy;

/**
 * Scopes select and autocomplete sources to the active company.
 *
 * Business screens are filtered for every user, administrators included.
 * Tables with an idempresa column are filtered directly; tables owned through
 * their fiscal year (accounts, subaccounts) through the company's exercises.
 * The company list of a business screen holds only the active company, so
 * new records start in it. Shared master data (customers, suppliers,
 * products) and administrative tables are left untouched.
 */
class CodeModel extends CoreCodeModel
{
    private const EXEMPT_TABLES = [
        'attached_files',
        'multicompany_user_company',
        'pages',
        'pages_options',
        'roles',
        'roles_access',
        'roles_users',
        'settings',
        'users',
    ];

    /** @var array<string, string> table => owning column, '' when not company-owned */
    private static $companyTables = [];

    public static function all(
        string $tableName,
        string $fieldCode,
        string $fieldDescription,
        bool $addEmpty = true,
        array $where = []
    ): array {
        return parent::all($tableName, $fieldCode, $fieldDescription, $addEmpty, self::scopeWhere($tableName, $where));
    }

    public static function search(
        string $tableName,
        string $fieldCode,
        string $fieldDescription,
        string $query,
        array $where = []
    ): array {
        return parent::search($tableName, $fieldCode, $fieldDescription, $query, self::scopeWhere($tableName, $where));
    }

    public function get(string $tableName, string $fieldCode, $code, string $fieldDescription)
    {
        $companyId = self::activeCompanyForScoping();
        if (
            null !== $companyId
            && is_scalar($code)
            && '' !== self::companyColumn($tableName)
            && 1 === preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $fieldCode)
        ) {
            $where = self::scopeWhere($tableName, [Where::eq($fieldCode, $code)]);
            if (0 === DbQuery::table($tableName)->where($where)->count()) {
                return new static();
            }
        }

        return parent::get($tableName, $fieldCode, $code, $fieldDescription);
    }

    private static function activeCompanyForScoping(): ?int
    {
        $companyId = CompanyContext::companyId();
        if (null === $companyId) {
            return null;
        }

        // Administrative screens (companies, users, roles...) stay global.
        // Business screens are always scoped, administrators included.
        $controller = (string)Session::get('controllerName', '');
        if ('' !== $controller && ControllerPolicy::isAdministrativeUi($controller)) {
            return null;
        }

        return $companyId;
    }

    private static function scopeWhere(string $tableName, array $where): array
    {
        $companyId = self::activeCompanyForScoping();
        $column = self::companyColumn($tableName);
        if (null === $companyId || '' === $column) {
            return $where;
        }

        $where[] = 'idempresa' === $column ?
            Where::eq('idempresa', $companyId) :
            Where::in('codejercicio', 'SELECT codejercicio FROM ejercicios WHERE idempresa = ' . $companyId);

        return $where;
    }

    private static function companyColumn(string $tableName): string
    {
        if (in_array($tableName, self::EXEMPT_TABLES, true) || str_starts_with($tableName, 'Join\\')) {
            return '';
        }

        if (false === array_key_exists($tableName, self::$companyTables)) {
            $columns = 1 === preg_match('/^[a-zA-Z0-9_]+$/', $tableName) && self::db()->tableExists($tableName) ?
                self::db()->getColumns($tableName) : [];
            self::$companyTables[$tableName] = isset($columns['idempresa']) ? 'idempresa' :
                (isset($columns['codejercicio']) && 'ejercicios' !== $tableName ? 'codejercicio' : '');
        }

        return self::$companyTables[$tableName];
    }
}
