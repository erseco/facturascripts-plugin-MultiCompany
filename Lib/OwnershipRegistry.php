<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\Where;

/**
 * Single source of truth for data ownership.
 *
 * Direct ownership comes from a real idempresa column. Indirect ownership
 * follows the documented parent relationship (document lines, accounting
 * lines, accounts of an exercise, stock of a warehouse...). Master data that
 * the core shares between companies is explicitly listed, and anything not
 * classified is UNSUPPORTED: never assumed safe.
 */
final class OwnershipRegistry
{
    public const ADMIN = 'admin';
    public const DIRECT = 'direct';
    public const INDIRECT = 'indirect';
    public const SHARED = 'shared';
    public const UNSUPPORTED = 'unsupported';

    /** Administrative or global configuration models. */
    private const ADMIN_MODELS = [
        'ApiAccess', 'ApiKey', 'AttachedFile', 'CodeModel', 'CronJob', 'EmailNotification',
        'EmailSent', 'Empresa', 'LogMessage', 'MultiCompanyDemoRecord', 'MultiCompanyUserCompany',
        'Page', 'PageFilter', 'PageOption', 'Role', 'RoleAccess', 'RoleUser', 'Settings', 'TotalModel', 'User',
        'WorkEvent',
    ];

    /**
     * Master data shared by every company in the core schema, and records
     * whose only owner is shared master data: customer and supplier bank
     * accounts (codcuenta is their own key, not a link to cuentasbanco),
     * product images and supplier references, points of interest.
     */
    private const SHARED_MODELS = [
        'AgenciaTransporte', 'Agente', 'Atributo', 'AtributoValor', 'Ciudad', 'Cliente', 'ConceptoPartida',
        'CodigoPostal', 'Contacto', 'CuentaBancoCliente', 'CuentaBancoProveedor', 'CuentaEspecial', 'Diario',
        'Divisa', 'EstadoDocumento', 'Familia', 'Fabricante', 'GrupoClientes', 'IdentificadorFiscal', 'Impuesto',
        'ImpuestoZona', 'Pais', 'Producto', 'ProductoImagen', 'ProductoProveedor', 'Proveedor', 'Provincia',
        'PuntoInteresCiudad', 'Retencion', 'Serie', 'Tarifa', 'Variante',
    ];

    /** Model => [parent model, foreign key]. */
    private const INDIRECT_PARENTS = [
        'LineaAlbaranCliente' => ['AlbaranCliente', 'idalbaran'],
        'LineaAlbaranProveedor' => ['AlbaranProveedor', 'idalbaran'],
        'LineaFacturaCliente' => ['FacturaCliente', 'idfactura'],
        'LineaFacturaProveedor' => ['FacturaProveedor', 'idfactura'],
        'LineaPedidoCliente' => ['PedidoCliente', 'idpedido'],
        'LineaPedidoProveedor' => ['PedidoProveedor', 'idpedido'],
        'LineaPresupuestoCliente' => ['PresupuestoCliente', 'idpresupuesto'],
        'LineaPresupuestoProveedor' => ['PresupuestoProveedor', 'idpresupuesto'],
        'PagoCliente' => ['ReciboCliente', 'idrecibo'],
        'PagoProveedor' => ['ReciboProveedor', 'idrecibo'],
        'Partida' => ['Asiento', 'idasiento'],
        'Stock' => ['Almacen', 'codalmacen'],
    ];

    /** Models owned through their fiscal year. */
    private const INDIRECT_EXERCISE_MODELS = ['Cuenta', 'Subcuenta'];

    /** Models that receive the write guard (direct and indirect ownership). */
    private const GUARDED_MODELS = [
        'AlbaranCliente', 'AlbaranProveedor', 'Almacen', 'Asiento', 'Cuenta', 'CuentaBanco',
        'Ejercicio', 'FacturaCliente', 'FacturaProveedor',
        'FormaPago', 'FormatoDocumento',
        'LineaAlbaranCliente', 'LineaAlbaranProveedor', 'LineaFacturaCliente', 'LineaFacturaProveedor',
        'LineaPedidoCliente', 'LineaPedidoProveedor', 'LineaPresupuestoCliente', 'LineaPresupuestoProveedor',
        'PagoCliente', 'PagoProveedor', 'Partida', 'PedidoCliente', 'PedidoProveedor',
        'PresupuestoCliente', 'PresupuestoProveedor', 'ReciboCliente', 'ReciboProveedor',
        'RegularizacionImpuesto', 'SecuenciaDocumento', 'Stock', 'Subcuenta',
    ];

    /** @var array<string, array<string, array>> */
    private static $columns = [];

    public static function forModel(string $modelName): string
    {
        if (in_array($modelName, self::ADMIN_MODELS, true)) {
            return self::ADMIN;
        }

        if (in_array($modelName, self::SHARED_MODELS, true)) {
            return self::SHARED;
        }

        if (null !== self::parentOf($modelName) || in_array($modelName, self::INDIRECT_EXERCISE_MODELS, true)) {
            return self::INDIRECT;
        }

        $declared = self::declaredModels()[$modelName] ?? null;
        if (self::ADMIN === $declared || self::SHARED === $declared) {
            return $declared;
        }

        $table = self::tableForModel($modelName);
        if (null === $table) {
            return self::UNSUPPORTED;
        }
        if ('company' === $declared) {
            // a plugin model is owned through its company or its fiscal year, nothing else
            $columns = self::modelColumns($modelName);
            return isset($columns['idempresa']) ? self::DIRECT
                : (isset($columns['codejercicio']) ? self::INDIRECT : self::UNSUPPORTED);
        }

        return in_array($modelName, self::GUARDED_MODELS, true) ? self::forTable($table) : self::UNSUPPORTED;
    }

    public static function forTable(string $tableName): string
    {
        if (
            in_array($tableName, ['empresas', 'users', 'pages', 'pages_options', 'roles', 'roles_access',
            'roles_users', 'settings', 'api_keys', 'api_access', 'attached_files', 'cron_jobs',
            'email_notifications', 'emails_sent', 'log_messages', 'multicompany_user_company',
            'multicompany_demo', Catalog::TABLE], true)
        ) {
            return self::ADMIN;
        }

        $columns = self::columns($tableName);
        if (isset($columns['idempresa'])) {
            return self::DIRECT;
        }

        if (isset($columns['codejercicio']) || isset($columns['idasiento']) || isset($columns['codalmacen'])) {
            return self::INDIRECT;
        }

        $model = self::modelForTable($tableName);
        if (null !== $model && in_array($model, self::SHARED_MODELS, true)) {
            return self::SHARED;
        }

        return self::UNSUPPORTED;
    }

    /** @return string[] core models and the company models that plugins declare */
    public static function guardedModels(): array
    {
        $declared = array_keys(array_filter(self::declaredModels(), static function ($ownership): bool {
            return 'company' === $ownership || is_array($ownership);
        }));

        return array_values(array_unique(array_merge(self::GUARDED_MODELS, $declared)));
    }

    /**
     * Company conditions to apply before querying a model.
     *
     * @return Where[]
     */
    public static function companyWhere(string $modelName, int $companyId): array
    {
        switch (self::forModel($modelName)) {
            case self::ADMIN:
            case self::SHARED:
                return [];

            case self::DIRECT:
                $where = [Where::eq('idempresa', $companyId)];
                if (
                    'company' === (self::declaredModels()[$modelName] ?? null)
                    && isset(self::modelColumns($modelName)['codejercicio'])
                ) {
                    // a plugin record also carries its fiscal year: both must be of the company
                    $where[] = Where::in('codejercicio', self::exerciseSubquery($companyId));
                }
                return $where;

            case self::INDIRECT:
                if (in_array($modelName, self::INDIRECT_EXERCISE_MODELS, true)) {
                    return [Where::in('codejercicio', self::exerciseSubquery($companyId))];
                }
                if (null !== self::parentOf($modelName)) {
                    return [self::parentWhere($modelName, $companyId)];
                }
                break;
        }

        $table = self::tableForModel($modelName);
        if (null !== $table) {
            $columns = self::columns($table);
            if (isset($columns['codejercicio'])) {
                return [Where::in('codejercicio', self::exerciseSubquery($companyId))];
            }
            if (isset($columns['idasiento'])) {
                return [Where::in('idasiento', self::entrySubquery($companyId))];
            }
            if (isset($columns['codalmacen'])) {
                return [Where::in('codalmacen', self::warehouseSubquery($companyId))];
            }
        }

        return [];
    }

    /** @return array{0: string, 1: string}|null */
    public static function parentOf(string $modelName): ?array
    {
        if (isset(self::INDIRECT_PARENTS[$modelName])) {
            return self::INDIRECT_PARENTS[$modelName];
        }

        $models = self::declaredModels();
        $link = $models[$modelName] ?? null;
        if (!is_array($link) || !isset(self::modelColumns($modelName)[$link['key']])) {
            return null;
        }

        // A notification can belong to a cycle whose subscription carries the company.
        $owner = $link['parent'];
        $next = $models[$owner] ?? null;
        if (is_array($next)) {
            if (!isset(self::modelColumns($owner)[$next['key']])) {
                return null;
            }
            $owner = $next['parent'];
        }

        return self::ownsDirectly($owner) ? [$link['parent'], $link['key']] : null;
    }

    /**
     * The last model must own its records directly. Longer paths and loops stop here.
     */
    private static function ownsDirectly(string $parentModel): bool
    {
        if (isset(self::INDIRECT_PARENTS[$parentModel]) || is_array(self::declaredModels()[$parentModel] ?? null)) {
            return false;
        }

        if (false === in_array(self::forModel($parentModel), [self::DIRECT, self::INDIRECT], true)) {
            return false;
        }

        $columns = self::modelColumns($parentModel);
        return isset($columns['idempresa']) || isset($columns['codejercicio']);
    }

    /**
     * Columns of a model's table. FacturaScripts creates a plugin table the
     * first time its model is used, so a missing table is created first.
     *
     * @return array<string, array>
     */
    private static function modelColumns(string $modelName): array
    {
        $table = self::tableForModel($modelName);
        if (null === $table) {
            return [];
        }

        $columns = self::columns($table);
        if (empty($columns)) {
            $class = '\\FacturaScripts\\Dinamic\\Model\\' . $modelName;
            new $class();
            unset(self::$columns[$table]);
            $columns = self::columns($table);
        }

        return $columns;
    }

    /** @return array<string, array> */
    private static function columns(string $tableName): array
    {
        if (array_key_exists($tableName, self::$columns)) {
            return self::$columns[$tableName];
        }

        try {
            $dataBase = new DataBase();
            $dataBase->connect();
            self::$columns[$tableName] = $dataBase->tableExists($tableName) ?
                $dataBase->getColumns($tableName) : [];
        } catch (\Throwable $exception) {
            self::$columns[$tableName] = [];
        }

        return self::$columns[$tableName];
    }

    /**
     * Ownership that plugins declare for their own models in multicompany.json:
     * "company", "shared", "admin" or {"parent": "Model", "key": "field"}.
     * Core models keep the classification above.
     *
     * @return array<string, string|array{parent: string, key: string}>
     */
    private static function declaredModels(): array
    {
        $models = [];
        foreach (PluginDeclarations::get('models') as $name => $ownership) {
            $valid = in_array($ownership, [self::ADMIN, self::SHARED, 'company'], true)
                || (is_array($ownership) && is_string($ownership['parent'] ?? null)
                    && is_string($ownership['key'] ?? null)
                    && 1 === preg_match('/^[A-Za-z0-9_]+$/D', $ownership['parent'] . $ownership['key']));
            if (is_string($name) && $valid && false === self::isCoreModel($name)) {
                $models[$name] = $ownership;
            }
        }

        return $models;
    }

    private static function isCoreModel(string $modelName): bool
    {
        return is_file(FS_FOLDER . '/Core/Model/' . $modelName . '.php');
    }

    private static function entrySubquery(int $companyId): string
    {
        return 'SELECT idasiento FROM asientos WHERE idempresa = ' . $companyId;
    }

    private static function exerciseSubquery(int $companyId): string
    {
        return 'SELECT codejercicio FROM ejercicios WHERE idempresa = ' . $companyId;
    }

    private static function modelForTable(string $tableName): ?string
    {
        foreach (self::SHARED_MODELS as $modelName) {
            if (self::tableForModel($modelName) === $tableName) {
                return $modelName;
            }
        }

        return null;
    }

    private static function parentWhere(string $modelName, int $companyId): Where
    {
        [$parentModel, $field] = self::parentOf($modelName);
        $parentClass = '\\FacturaScripts\\Dinamic\\Model\\' . $parentModel;
        if (false === class_exists($parentClass)) {
            return Where::eq($field, -1);
        }

        $table = $parentClass::tableName();
        $column = $parentClass::primaryColumn();
        $owner = Where::multiSql(self::companyWhere($parentModel, $companyId));
        if ('' === $owner) {
            throw new \LogicException('A parent must have an ownership condition');
        }

        return Where::in($field, 'SELECT ' . $column . ' FROM ' . $table . ' WHERE ' . $owner);
    }

    private static function tableForModel(string $modelName): ?string
    {
        $class = '\\FacturaScripts\\Dinamic\\Model\\' . $modelName;
        if (false === class_exists($class)) {
            return null;
        }

        return $class::tableName();
    }

    private static function warehouseSubquery(int $companyId): string
    {
        return 'SELECT codalmacen FROM almacenes WHERE idempresa = ' . $companyId;
    }
}
