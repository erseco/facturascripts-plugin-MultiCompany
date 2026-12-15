<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\KernelException;
use FacturaScripts\Core\Lib\ExtendedController\EditView;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Ejercicio;

/**
 * Server-side company scoping for the native list and edit controllers.
 *
 * Restrictions are prepared from createViews(), before the controller runs
 * its data queries, and verified again after loading as defence in depth.
 */
final class CompanyScope
{
    /** @var \WeakMap|null */
    private static $prepared;

    public static function isEnabled(): bool
    {
        return null !== CompanyContext::companyId();
    }

    /**
     * Adds the company condition to a view before the controller loads data.
     *
     * @param mixed $view
     */
    public static function prepareView($view): void
    {
        $companyId = CompanyContext::companyId();
        if (null === $companyId || null === $view->model || self::isPrepared($view)) {
            return;
        }

        if (
            $view instanceof EditView
            || $view instanceof \FacturaScripts\Core\Lib\ExtendedController\EditListView
        ) {
            return;
        }

        self::markPrepared($view);

        $model = $view->model;
        if ($model instanceof \FacturaScripts\Dinamic\Model\Join\StockProducto) {
            self::addWhere($view, [Where::in('codalmacen', self::warehouseSubquery($companyId))]);
            return;
        }

        $modelName = self::modelName($model);
        if (in_array($modelName, ['TarifaProducto', 'VarianteProducto'], true)) {
            return;
        }
        if ('PartidaAsiento' === $modelName) {
            return;
        }

        $ownership = OwnershipRegistry::forModel($modelName);
        if (in_array($ownership, [OwnershipRegistry::ADMIN, OwnershipRegistry::SHARED], true)) {
            return;
        }

        if ($ownership === OwnershipRegistry::UNSUPPORTED) {
            if (false === CompanyContext::isAdmin()) {
                throw new KernelException('AccessDenied', Tools::trans('multicompany-access-denied'));
            }
            return;
        }

        self::addWhere($view, OwnershipRegistry::companyWhere($modelName, $companyId));
    }

    /**
     * Verifies an already loaded view. Edit views cannot be filtered before
     * loading, so their record is validated here before rendering or export.
     *
     * @param mixed $view
     */
    public static function applyToView($view): void
    {
        $companyId = CompanyContext::companyId();
        if (null === $companyId || null === $view->model) {
            return;
        }

        if ($view instanceof EditView) {
            if ($view->model->exists()) {
                CompanyWritePolicy::assertModelBelongsTo($view->model, $companyId);
            }
            return;
        }

        if ($view instanceof \FacturaScripts\Core\Lib\ExtendedController\EditListView) {
            self::scopeEditListView($view, $companyId);
            return;
        }

        if (false === self::isPrepared($view)) {
            self::prepareView($view);
            if ($view instanceof \FacturaScripts\Core\Lib\ExtendedController\ListView) {
                $view->loadData();
            }
        }
    }

    public static function isExempt($model): bool
    {
        if (null === $model) {
            return true;
        }

        $ownership = OwnershipRegistry::forModel(self::modelName($model));

        return in_array($ownership, [OwnershipRegistry::ADMIN, OwnershipRegistry::SHARED], true);
    }

    public static function modelName($model): string
    {
        if (method_exists($model, 'modelClassName')) {
            return $model->modelClassName();
        }

        $parts = explode('\\', get_class($model));

        return end($parts);
    }

    /**
     * Company condition for a model, or an empty array when it is not
     * directly or indirectly company-owned.
     *
     * @param mixed $model
     *
     * @return Where[]
     */
    public static function whereFor($model): array
    {
        $companyId = CompanyContext::companyId();
        if (null === $companyId) {
            return [];
        }

        $modelName = self::modelName($model);
        $ownership = OwnershipRegistry::forModel($modelName);
        if (in_array($ownership, [OwnershipRegistry::DIRECT, OwnershipRegistry::INDIRECT], true)) {
            return OwnershipRegistry::companyWhere($modelName, $companyId);
        }

        return [];
    }

    public static function assertExercise(string $code, int $companyId): void
    {
        $exercise = new Ejercicio();
        if (false === $exercise->load($code) || (int)$exercise->idempresa !== $companyId) {
            throw new KernelException('AccessDenied', Tools::trans('multicompany-access-denied'));
        }
    }

    /** @param Where[] $where */
    private static function addWhere($view, array $where): void
    {
        if (empty($where)) {
            return;
        }

        foreach ($where as $condition) {
            $view->where[] = $condition;
        }
    }

    private static function scopeEditListView($view, int $companyId): void
    {
        $modelName = self::modelName($view->model);
        $ownership = OwnershipRegistry::forModel($modelName);
        if (in_array($ownership, [OwnershipRegistry::ADMIN, OwnershipRegistry::SHARED], true)) {
            return;
        }

        if ($ownership === OwnershipRegistry::UNSUPPORTED) {
            if (false === CompanyContext::isAdmin()) {
                throw new KernelException('AccessDenied', Tools::trans('multicompany-access-denied'));
            }
            return;
        }

        foreach (OwnershipRegistry::companyWhere($modelName, $companyId) as $condition) {
            $view->where[] = $condition;
        }
        $view->loadData();
    }

    private static function isPrepared($view): bool
    {
        self::$prepared = self::$prepared ?? new \WeakMap();

        return isset(self::$prepared[$view]);
    }

    private static function markPrepared($view): void
    {
        self::$prepared = self::$prepared ?? new \WeakMap();
        self::$prepared[$view] = true;
    }

    private static function warehouseSubquery(int $companyId): string
    {
        return 'SELECT codalmacen FROM almacenes WHERE idempresa = ' . $companyId;
    }
}
