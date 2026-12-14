<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\KernelException;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Ejercicio;

/**
 * Server-side company scoping for the native list and edit controllers.
 *
 * List views of company-owned models are re-loaded with an extra idempresa
 * condition. Edit views are reloaded with the same condition, so a record of
 * another company cannot be opened by manipulating its code in the URL.
 */
final class CompanyScope
{
    /** Models that are administrative configuration or plugin state, not company business data. */
    private const EXEMPT_MODELS = [
        'ApiKey',
        'AttachedFile',
        'CodeModel',
        'Empresa',
        'MultiCompanyUserCompany',
        'Page',
        'PageOption',
        'Role',
        'RoleUser',
        'Settings',
        'User',
    ];

    public static function isEnabled(): bool
    {
        return null !== CompanyContext::companyId();
    }

    public static function isExempt($model): bool
    {
        if (null === $model || false === method_exists($model, 'modelClassName')) {
            return true;
        }

        return in_array($model->modelClassName(), self::EXEMPT_MODELS, true);
    }

    /**
     * Applies the active company to a view after the controller has loaded it.
     *
     * @param mixed $controller
     * @param mixed $view
     */
    public static function applyToView($controller, string $viewName, $view): void
    {
        $companyId = CompanyContext::companyId();
        if (null === $companyId || null === $view->model) {
            return;
        }

        if ($view->model instanceof \FacturaScripts\Dinamic\Model\Join\StockProducto) {
            self::scopeStockView($view, $companyId);
            return;
        }

        if (self::isExempt($view->model)) {
            return;
        }

        if ($view->model->hasColumn('idempresa')) {
            self::scopeViewByCompany($controller, $view, $companyId);
            return;
        }

        if ($view->model->hasColumn('codejercicio') && !empty($view->model->codejercicio)) {
            self::assertExercise($view->model->codejercicio, $companyId);
        }
    }

    /**
     * Company condition for a model, or an empty array when the model is not
     * directly company-owned.
     */
    public static function whereFor($model): array
    {
        $companyId = CompanyContext::companyId();
        if (null === $companyId || self::isExempt($model) || false === $model->hasColumn('idempresa')) {
            return [];
        }

        return [Where::eq('idempresa', $companyId)];
    }

    public static function assertExercise(string $code, int $companyId): void
    {
        $exercise = new Ejercicio();
        if ($exercise->load($code) && (int)$exercise->idempresa !== $companyId) {
            throw new KernelException('AccessDenied', Tools::trans('multicompany-access-denied'));
        }
    }

    /**
     * Stock is company-owned through the warehouse, but the join view has no
     * idempotent column. It is limited to the warehouses of the active company.
     *
     * @param mixed $view
     */
    private static function scopeStockView($view, int $companyId): void
    {
        $codes = [];
        foreach (\FacturaScripts\Dinamic\Model\Almacen::all([Where::eq('idempresa', $companyId)]) as $warehouse) {
            $codes[] = $warehouse->codalmacen;
        }

        $view->loadData('', empty($codes) ? [Where::isNull('idstock')] : [Where::in('codalmacen', $codes)]);
    }

    /**
     * @param mixed $controller
     * @param mixed $view
     */
    private static function scopeViewByCompany($controller, $view, int $companyId): void
    {
        $where = Where::eq('idempresa', $companyId);

        if ($view instanceof \FacturaScripts\Core\Lib\ExtendedController\EditView) {
            if ($view->model->exists()) {
                CompanyWritePolicy::assertModelBelongsTo($view->model, $companyId);
            }
            return;
        }

        if ($view instanceof \FacturaScripts\Core\Lib\ExtendedController\EditListView) {
            // EditListView replaces the where array, so the parent filter is preserved explicitly
            $view->where[] = $where;
            $view->loadData();
            return;
        }

        $view->loadData('', [$where]);
    }
}
