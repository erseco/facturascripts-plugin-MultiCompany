<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\KernelException;
use FacturaScripts\Core\Tools;
use FacturaScripts\Dinamic\Model\Asiento;

/**
 * Company-aware write policy enforced on every model save and delete.
 *
 * Model-level checks are the only reliable server-side guard for record
 * writes: hiding a menu entry or filtering a list does not stop a crafted
 * POST, an autocomplete widget or a stale browser tab from saving a record.
 */
final class CompanyWritePolicy
{
    /** Line model => [foreign key, parent model]. */
    private const LINE_PARENTS = [
        'LineaAlbaranCliente' => ['idalbaran', 'AlbaranCliente'],
        'LineaAlbaranProveedor' => ['idalbaran', 'AlbaranProveedor'],
        'LineaFacturaCliente' => ['idfactura', 'FacturaCliente'],
        'LineaFacturaProveedor' => ['idfactura', 'FacturaProveedor'],
        'LineaPedidoCliente' => ['idpedido', 'PedidoCliente'],
        'LineaPedidoProveedor' => ['idpedido', 'PedidoProveedor'],
        'LineaPresupuestoCliente' => ['idpresupuesto', 'PresupuestoCliente'],
        'LineaPresupuestoProveedor' => ['idpresupuesto', 'PresupuestoProveedor'],
    ];

    /** @param mixed $model */
    public static function check($model): bool
    {
        $companyId = CompanyContext::companyId();
        if (null === $companyId || CompanyScope::isExempt($model)) {
            return true;
        }

        self::checkFormContext($companyId);
        self::assertModelBelongsTo($model, $companyId);

        return true;
    }

    /**
     * Verifies that an existing record (or the references it points to)
     * belongs to the given company. Used by write guards and by read scoping.
     *
     * @param mixed $model
     */
    public static function assertModelBelongsTo($model, int $companyId): void
    {
        if (CompanyScope::isExempt($model)) {
            return;
        }

        self::checkDirectCompany($model, $companyId);
        self::checkExercise($model, $companyId);
        self::checkAccountEntry($model, $companyId);
        self::checkParentDocument($model, $companyId);
    }

    /** @param mixed $model */
    private static function checkAccountEntry($model, int $companyId): void
    {
        if (false === $model->hasColumn('idasiento') || empty($model->idasiento)) {
            return;
        }

        $entry = new Asiento();
        if (false === $entry->load((string)$model->idasiento)) {
            return;
        }

        if (!empty($entry->idempresa) && (int)$entry->idempresa !== $companyId) {
            self::deny();
        }

        if (!empty($entry->codejercicio)) {
            CompanyScope::assertExercise((string)$entry->codejercicio, $companyId);
        }
    }

    /** @param mixed $model */
    private static function checkDirectCompany($model, int $companyId): void
    {
        if (false === $model->hasColumn('idempresa')) {
            return;
        }

        $value = (int)$model->idempresa;

        // new records are always created in the active company
        if (false === $model->exists()) {
            $model->idempresa = $companyId;
            return;
        }

        if (!empty($value) && $value !== $companyId) {
            self::deny();
        }
    }

    /** @param mixed $model */
    private static function checkExercise($model, int $companyId): void
    {
        if ($model->hasColumn('codejercicio') && !empty($model->codejercicio)) {
            CompanyScope::assertExercise((string)$model->codejercicio, $companyId);
        }
    }

    /**
     * Rejects a form rendered in one company and submitted after switching to
     * another one in a different tab. The hidden field is added by the plugin
     * JavaScript at page load, so old tabs keep the old company value.
     */
    private static function checkFormContext(int $companyId): void
    {
        if (false === isset($_POST['multicompany_context'])) {
            return;
        }

        if ((int)$_POST['multicompany_context'] !== $companyId) {
            throw new KernelException('AccessDenied', Tools::trans('multicompany-stale-form'));
        }
    }

    /** @param mixed $model */
    private static function checkParentDocument($model, int $companyId): void
    {
        $class = $model->modelClassName();
        if (false === isset(self::LINE_PARENTS[$class])) {
            return;
        }

        [$field, $parentClass] = self::LINE_PARENTS[$class];
        if (false === $model->hasColumn($field) || empty($model->{$field})) {
            return;
        }

        $parentName = '\\FacturaScripts\\Dinamic\\Model\\' . $parentClass;
        if (false === class_exists($parentName)) {
            return;
        }

        $parent = new $parentName();
        if (
            $parent->load((string)$model->{$field}) && !empty($parent->idempresa)
            && (int)$parent->idempresa !== $companyId
        ) {
            self::deny();
        }
    }

    private static function deny(): void
    {
        throw new KernelException('AccessDenied', Tools::trans('multicompany-cross-company-denied'));
    }
}
