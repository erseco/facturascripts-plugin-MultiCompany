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

        if (isset(self::INDIRECT_PARENTS[$modelName]) || in_array($modelName, self::INDIRECT_EXERCISE_MODELS, true)) {
            return self::INDIRECT;
        }

        if (!in_array($modelName, self::GUARDED_MODELS, true)) {
            return self::UNSUPPORTED;
        }

        $table = self::tableForModel($modelName);
        return null === $table ? self::UNSUPPORTED : self::forTable($table);
    }

    public static function forTable(string $tableName): string
    {
        if (
            in_array($tableName, ['empresas', 'users', 'pages', 'pages_options', 'roles', 'roles_access',
            'roles_users', 'settings', 'api_keys', 'api_access', 'attached_files', 'cron_jobs',
            'email_notifications', 'emails_sent', 'log_messages', 'multicompany_user_company',
            'multicompany_demo'], true)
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

    /** @return string[] */
    public static function guardedModels(): array
    {
        return self::GUARDED_MODELS;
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
                return [Where::eq('idempresa', $companyId)];

            case self::INDIRECT:
                if (in_array($modelName, self::INDIRECT_EXERCISE_MODELS, true)) {
                    return [Where::in('codejercicio', self::exerciseSubquery($companyId))];
                }
                if (isset(self::INDIRECT_PARENTS[$modelName])) {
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
        return self::INDIRECT_PARENTS[$modelName] ?? null;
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
        [$parentModel, $field] = self::INDIRECT_PARENTS[$modelName];
        $parentClass = '\\FacturaScripts\\Dinamic\\Model\\' . $parentModel;
        if (false === class_exists($parentClass)) {
            return Where::eq($field, -1);
        }

        $table = $parentClass::tableName();
        $column = $parentClass::primaryColumn();

        return Where::in($field, 'SELECT ' . $column . ' FROM ' . $table . ' WHERE idempresa = ' . $companyId);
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
