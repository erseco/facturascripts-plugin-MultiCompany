<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\DbQuery;
use FacturaScripts\Core\KernelException;
use FacturaScripts\Core\Lib\ExtendedController\EditListView;
use FacturaScripts\Core\Lib\ExtendedController\EditView;
use FacturaScripts\Core\Lib\ExtendedController\ListView;
use FacturaScripts\Core\Lib\ListFilter\SelectFilter;
use FacturaScripts\Core\Model\CodeModel;
use FacturaScripts\Core\Session;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\Join\StockProducto;

/**
 * Server-side company scoping for the native list and edit controllers.
 *
 * List conditions are added from createViews(), before the controller runs
 * its queries. Edit-list tabs receive their conditions from the controller,
 * so they are filtered again after loading, discarding every previous row.
 * A tab whose model has no known owner is switched off for restricted users
 * instead of rejecting the whole page.
 */
final class CompanyScope
{
    /** Join models already filtered by their parent document or product. */
    private const PARENT_FILTERED = ['PartidaAsiento', 'TarifaProducto', 'VarianteProducto'];

    /** List filter field => table of company-owned options (the column has the same name) */
    private const OWNED_OPTIONS = [
        'codalmacen' => 'almacenes',
        'codejercicio' => 'ejercicios',
        'codpago' => 'formaspago',
        'idempresa' => 'empresas',
    ];

    /** Global totals of shared master data: model => [columns, filters and order fields]. */
    private const GLOBAL_AGGREGATES = [
        'Cliente' => [['current-risk'], ['riesgoalcanzado']],
        'Producto' => [['stock'], ['stockfis']],
        'Variante' => [['stock'], ['stockfis']],
        'VarianteProducto' => [['stock'], ['variantes.stockfis']],
    ];

    /** @var \WeakMap|null */
    private static $prepared;

    /**
     * Suffix for the page title of master data shared by every company
     * (the core cuts tab titles at 15 characters, so the heading carries it).
     */
    public static function sharedDataLabel(array $views, bool $fullCatalog = false): string
    {
        $main = reset($views);
        if (!$main || null === $main->model || !self::isEnabled()) {
            return '';
        }

        $name = self::modelName($main->model);
        if (isset(Catalog::KEYS[$name])) {
            $label = $fullCatalog ? 'multicompany-catalog-full' : 'multicompany-catalog-company';
            return ' · ' . Tools::trans($main instanceof ListView ? $label : 'multicompany-shared-record');
        }

        return OwnershipRegistry::SHARED === OwnershipRegistry::forModel($name)
            ? ' · ' . Tools::trans('multicompany-shared-data') : '';
    }

    public static function prepareViews(array $views, string $activeTab, bool $fullCatalog = false): void
    {
        $companyId = CompanyContext::companyId();
        if (null === $companyId) {
            return;
        }

        $admin = CompanyContext::isAdmin();
        foreach ($views as $name => $view) {
            if (false === self::prepareView($view, $fullCatalog && $name === array_key_first($views))) {
                $view->settings['active'] = false;
                if ($name === $activeTab) {
                    throw new KernelException('AccessDenied', Tools::trans('multicompany-tab-unavailable'));
                }
            }

            if (null !== $view->model) {
                self::markGlobalAggregates($view, $admin);
            }
            if (!$admin) {
                self::removeButtons($view, ActionPolicy::ADMIN_ACTIONS);
            }
            self::scopeFilterOptions($view, $companyId);
        }
    }

    public static function isEnabled(): bool
    {
        return null !== CompanyContext::companyId();
    }

    /**
     * List filters take their options from the core's cached data sources,
     * which hold every company's warehouses, payment methods and fiscal years.
     * In a business page only the active company's options are offered:
     * their names are that company's data. Administrative pages stay global.
     *
     * @param mixed $view
     */
    private static function scopeFilterOptions($view, int $companyId): void
    {
        $controller = (string)Session::get('controllerName');
        if (empty($view->filters) || ('' !== $controller && ControllerPolicy::isAdministrativeUi($controller))) {
            return;
        }

        foreach ($view->filters as $filter) {
            // a field can carry its table: stocks.codalmacen
            $column = substr((string)strrchr('.' . ($filter->field ?? ''), '.'), 1);
            $table = self::OWNED_OPTIONS[$column] ?? null;
            if (null === $table || false === $filter instanceof SelectFilter) {
                continue;
            }

            $allowed = 'empresas' === $table ? [(string)$companyId] : array_map('strval', array_column(
                DbQuery::table($table)->select($column)->whereEq('idempresa', $companyId)->get(),
                $column
            ));
            $kept = [];
            foreach ($filter->values as $key => $data) {
                $code = $data instanceof CodeModel ? $data->code : (is_array($data) ? ($data['code'] ?? null) : $key);
                if (null === $code || '' === (string)$code || in_array((string)$code, $allowed, true)) {
                    $kept[$key] = $data;
                }
            }
            $filter->values = $kept;
        }
    }

    /**
     * Adds the company condition to a view before the controller loads data.
     * Returns false when the view must not be shown to the current user.
     *
     * @param mixed $view
     */
    public static function prepareView($view, bool $fullCatalog = false): bool
    {
        $companyId = CompanyContext::companyId();
        if (null === $companyId || null === $view->model) {
            return true;
        }

        $modelName = self::modelName($view->model);
        if (self::isHidden($view, $modelName)) {
            return false;
        }

        if ($view instanceof EditView || $view instanceof EditListView || self::isPrepared($view)) {
            return true;
        }

        self::markPrepared($view);
        $key = Catalog::KEYS[$modelName] ?? null;
        if (null !== $key && !$fullCatalog) {
            $view->where[] = Catalog::condition($key, $companyId);
        }
        if ('Variante' === $modelName) {
            $view->where[] = Catalog::condition('idproducto', $companyId);
        }
        if (in_array($modelName, ['CuentaBancoCliente', 'CuentaBancoProveedor', 'Contacto'], true)) {
            $controller = Session::get('controllerName');
            if ('ListCliente' === $controller || 'ListProveedor' === $controller) {
                $field = 'ListCliente' === $controller ? 'codcliente' : 'codproveedor';
                $view->where[] = Catalog::condition($field, $companyId);
            }
        }
        if ($view->model instanceof StockProducto) {
            $view->where[] = Where::in('codalmacen', OwnershipRegistry::warehouseSubquery($companyId));
            return true;
        }

        if (false === in_array($modelName, self::PARENT_FILTERED, true)) {
            foreach (OwnershipRegistry::companyWhere($modelName, $companyId) as $condition) {
                $view->where[] = $condition;
            }
        }

        return true;
    }

    /**
     * Verifies an already loaded view before rendering or export.
     *
     * @param mixed $view
     */
    public static function applyToView($view): void
    {
        $companyId = CompanyContext::companyId();
        if (null === $companyId || null === $view->model) {
            return;
        }

        $modelName = self::modelName($view->model);
        if (self::isHidden($view, $modelName)) {
            if ($view instanceof EditView) {
                // a form never shows a record it is not allowed to (another user's profile)
                throw new KernelException('AccessDenied', Tools::trans('multicompany-cross-company-denied'));
            }
            $view->cursor = [];
            $view->count = 0;
            $view->settings['active'] = false;
            return;
        }

        if ($view instanceof EditView) {
            if ($view->model->exists()) {
                CompanyWritePolicy::assertModelBelongsTo($view->model, $companyId);
            } elseif (property_exists($view->model, 'idempresa')) {
                // a new record starts in the active company, not in the default one
                $view->model->idempresa = $companyId;
            }
            return;
        }

        if ($view instanceof EditListView) {
            $where = OwnershipRegistry::companyWhere($modelName, $companyId);
            if (empty($where)) {
                return;
            }

            // the native loadData() keeps the previous cursor when the new count is zero
            $view->cursor = [];
            $view->count = 0;
            $view->loadData('', array_merge($view->where, $where));
            return;
        }

        if (false === self::isPrepared($view) && self::prepareView($view) && $view instanceof ListView) {
            $view->loadData();
        }
    }

    public static function modelName($model): string
    {
        if (method_exists($model, 'modelClassName')) {
            return $model->modelClassName();
        }

        $parts = explode('\\', get_class($model));

        return end($parts);
    }

    public static function assertExercise(string $code, int $companyId): void
    {
        $exercise = new Ejercicio();
        if (false === $exercise->load($code) || (int)$exercise->idempresa !== $companyId) {
            throw new KernelException('AccessDenied', Tools::trans('multicompany-access-denied'));
        }
    }

    /**
     * Shared records carry totals of every company: administrators see them
     * labelled as such, restricted users do not see them.
     */
    private static function markGlobalAggregates($view, bool $admin): void
    {
        [$columns, $fields] = self::GLOBAL_AGGREGATES[self::modelName($view->model)] ?? [[], []];
        foreach ($columns as $name) {
            $column = $view->columnForName($name);
            if ($admin && null !== $column) {
                $column->title = 'multicompany-global-' . $name;
            } elseif (null !== $column) {
                $view->disableColumn($name);
            }
        }
        // only list views have filters and sort options
        if ($admin || !$fields || false === property_exists($view, 'filters')) {
            return;
        }
        foreach ($view->filters as $key => $filter) {
            if (in_array($filter->field ?? $key, $fields, true)) {
                unset($view->filters[$key]);
            }
        }
        foreach ($view->orderOptions ?? [] as $key => $option) {
            if (array_intersect($fields, $option['fields'] ?? [])) {
                unset($view->orderOptions[$key]);
            }
        }
    }

    /**
     * Hides the buttons of actions the user cannot run. The native rows offer
     * no way to remove a button, so their children are filtered in place.
     *
     * @param mixed $view
     */
    private static function removeButtons($view, array $actions): void
    {
        $filter = static function (array $children) use (&$filter, $actions): array {
            $kept = [];
            foreach ($children as $key => $child) {
                if (in_array($child['action'] ?? '', $actions, true)) {
                    continue;
                }
                if (isset($child['children']) && is_array($child['children'])) {
                    $child['children'] = $filter($child['children']);
                }
                $kept[$key] = $child;
            }

            return $kept;
        };

        foreach (['actions', 'footer'] as $type) {
            $row = method_exists($view, 'getRow') ? $view->getRow($type) : null;
            if (is_object($row) && property_exists($row, 'children')) {
                $children = new \ReflectionProperty($row, 'children');
                $children->setValue($row, $filter($children->getValue($row)));
            }
        }
    }

    /**
     * Models without a known owner and administrative records (sent emails,
     * logs, settings...) are only shown to administrators. The one exception is
     * the user's own profile form, checked again once loaded (applyToView).
     *
     * @param mixed $view
     */
    private static function isHidden($view, string $modelName): bool
    {
        if (CompanyContext::isAdmin() || in_array($modelName, self::PARENT_FILTERED, true)) {
            return false;
        }
        // StockProducto has no company field. prepareView restricts this read-only list by warehouse.
        if ($view instanceof ListView && $view->model instanceof StockProducto) {
            return false;
        }

        $ownership = OwnershipRegistry::forModel($modelName);
        return OwnershipRegistry::UNSUPPORTED === $ownership
            || (OwnershipRegistry::ADMIN === $ownership && false === self::isOwnProfile($view, $modelName));
    }

    /** @param mixed $view */
    private static function isOwnProfile($view, string $modelName): bool
    {
        if (false === $view instanceof EditView || 'User' !== $modelName) {
            return false;
        }

        // before loading the form is empty; once loaded it must be the authenticated user
        $nick = (string)($view->model->nick ?? '');
        return '' === $nick || $nick === (string)CompanyContext::nick();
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
}
