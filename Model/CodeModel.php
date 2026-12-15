<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Model;

use FacturaScripts\Core\Model\CodeModel as CoreCodeModel;
use FacturaScripts\Core\Session;
use FacturaScripts\Core\Where;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;
use FacturaScripts\Plugins\MultiCompany\Lib\ControllerPolicy;

/**
 * Scopes select and autocomplete sources to the active company.
 *
 * Only non-administrator users are filtered, and only for tables that really
 * have an idempresa column. Shared master data (customers, suppliers,
 * products) and administrative tables are left untouched.
 */
class CodeModel extends CoreCodeModel
{
    private const EXEMPT_TABLES = [
        'attached_files',
        'empresas',
        'multicompany_user_company',
        'pages',
        'pages_options',
        'roles',
        'roles_access',
        'roles_users',
        'settings',
        'users',
    ];

    /** @var array<string, bool> */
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
            && self::tableHasCompany($tableName)
            && 1 === preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $fieldCode)
        ) {
            $sql = 'SELECT idempresa FROM ' . $tableName
                . ' WHERE ' . $fieldCode . ' = ' . self::db()->var2str($code);
            $rows = self::db()->select($sql);
            if (empty($rows) || (int)$rows[0]['idempresa'] !== $companyId) {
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
        if (null === $companyId || false === self::tableHasCompany($tableName)) {
            return $where;
        }

        $where[] = Where::eq('idempresa', $companyId);

        return $where;
    }

    private static function tableHasCompany(string $tableName): bool
    {
        if (in_array($tableName, self::EXEMPT_TABLES, true) || str_starts_with($tableName, 'Join\\')) {
            return false;
        }

        if (array_key_exists($tableName, self::$companyTables)) {
            return self::$companyTables[$tableName];
        }

        $hasCompany = false;
        if (1 === preg_match('/^[a-zA-Z0-9_]+$/', $tableName) && self::db()->tableExists($tableName)) {
            $columns = self::db()->getColumns($tableName);
            $hasCompany = isset($columns['idempresa']);
        }
        self::$companyTables[$tableName] = $hasCompany;

        return $hasCompany;
    }
}
