<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\KernelException;
use FacturaScripts\Core\Tools;

/**
 * Company-aware write policy enforced on every guarded model operation.
 *
 * It validates the persisted ownership (not only the mutable in-memory
 * values), refuses company reassignment, checks referenced records and
 * verifies the server-issued form context of browser mutations.
 */
final class CompanyWritePolicy
{
    /** Referenced model candidates for a foreign key column. */
    private const REFERENCES = [
        'idalbaran' => ['AlbaranCliente', 'AlbaranProveedor'],
        'idasiento' => ['Asiento'],
        'idfactura' => ['FacturaCliente', 'FacturaProveedor'],
        'idpedido' => ['PedidoCliente', 'PedidoProveedor'],
        'idpresupuesto' => ['PresupuestoCliente', 'PresupuestoProveedor'],
        'idrecibo' => ['ReciboCliente', 'ReciboProveedor'],
    ];

    /** @param mixed $model */
    public static function check($model): bool
    {
        $companyId = CompanyContext::companyId();
        $modelName = CompanyScope::modelName($model);
        $ownership = OwnershipRegistry::forModel($modelName);
        if ($ownership === OwnershipRegistry::ADMIN) {
            return true;
        }

        if (null === $companyId) {
            if (self::isBrowserRequestWithSession() && false === CompanyContext::isAdmin()) {
                self::deny();
            }
            return true;
        }

        if ($ownership === OwnershipRegistry::UNSUPPORTED) {
            if (CompanyContext::isAdmin()) {
                return true;
            }
            self::deny();
        }

        self::checkFormContext($companyId);

        if ($ownership === OwnershipRegistry::SHARED) {
            return true;
        }

        self::assertOwnership($model, $companyId);

        return true;
    }

    /**
     * Verifies that an existing record belongs to the company. Used by read
     * scoping as well: it never trusts a single mutable attribute.
     *
     * @param mixed $model
     */
    public static function assertModelBelongsTo($model, int $companyId): void
    {
        $ownership = OwnershipRegistry::forModel(CompanyScope::modelName($model));
        if ($ownership === OwnershipRegistry::ADMIN) {
            return;
        }

        if ($ownership === OwnershipRegistry::SHARED) {
            return;
        }

        if ($ownership === OwnershipRegistry::UNSUPPORTED) {
            if (false === CompanyContext::isAdmin()) {
                self::deny();
            }
            return;
        }

        self::assertRecordCompany($model, $companyId, 0);
    }

    /** @param mixed $model */
    private static function assertOwnership($model, int $companyId): void
    {
        $exists = $model->exists();
        $modelName = CompanyScope::modelName($model);
        if ($exists) {
            self::assertExistingValues($model, $companyId);
        } else {
            self::normalizeNewCompany($model, $companyId);
        }

        self::assertRecordCompany($model, $companyId, 0);
        self::assertReferences($model, $companyId);

        // parent foreign keys of an existing record can never be moved
        $parent = OwnershipRegistry::parentOf($modelName);
        if ($exists && null !== $parent) {
            [$parentModel, $field] = $parent;
            if ((string)$model->getOriginal($field) !== (string)$model->{$field}) {
                self::deny();
            }
        }
    }

    /** @param mixed $model */
    private static function assertExistingValues($model, int $companyId): void
    {
        if ($model->hasColumn('idempresa')) {
            $original = $model->getOriginal('idempresa');
            if (null === $original || '' === $original) {
                self::deny();
            }
            if ((int)$original !== (int)$model->idempresa) {
                self::deny();
            }
            if ((int)$original !== $companyId) {
                self::deny();
            }
        }

        foreach (['codejercicio', 'idasiento'] as $field) {
            if ($model->hasColumn($field) && (string)$model->getOriginal($field) !== (string)$model->{$field}) {
                self::deny();
            }
        }
    }

    /**
     * @param mixed $model
     */
    private static function assertRecordCompany($model, int $companyId, int $depth): void
    {
        if ($depth > 4) {
            self::deny();
        }

        $modelName = CompanyScope::modelName($model);
        $checked = false;

        if ($model->hasColumn('idempresa')) {
            $checked = true;
            if ((int)$model->idempresa !== $companyId) {
                self::deny();
            }
        }

        if ($model->hasColumn('codejercicio') && !empty($model->codejercicio)) {
            $checked = true;
            CompanyScope::assertExercise((string)$model->codejercicio, $companyId);
        }

        $parent = OwnershipRegistry::parentOf($modelName);
        if (null !== $parent) {
            $checked = true;
            [$parentModel, $field] = $parent;
            $value = (string)($model->{$field} ?? '');
            if ('' === $value) {
                self::deny();
            }

            $class = '\\FacturaScripts\\Dinamic\\Model\\' . $parentModel;
            if (false === class_exists($class)) {
                self::deny();
            }
            $record = new $class();
            if (false === $record->load($value)) {
                self::deny();
            }
            self::assertRecordCompany($record, $companyId, $depth + 1);
        }

        if ($model->hasColumn('idasiento') && !empty($model->idasiento)) {
            $checked = true;
            $entry = new \FacturaScripts\Dinamic\Model\Asiento();
            if (false === $entry->load((string)$model->idasiento)) {
                self::deny();
            }
            self::assertRecordCompany($entry, $companyId, $depth + 1);
        }

        if (false === $checked && false === CompanyContext::isAdmin()) {
            self::deny();
        }
    }

    /** @param mixed $model */
    private static function assertReferences($model, int $companyId): void
    {
        foreach (self::REFERENCES as $field => $candidates) {
            if (false === $model->hasColumn($field) || empty($model->{$field})) {
                continue;
            }

            $ordered = str_contains(CompanyScope::modelName($model), 'Proveedor')
                ? array_reverse($candidates) : $candidates;
            $found = false;
            foreach ($ordered as $candidate) {
                $class = '\\FacturaScripts\\Dinamic\\Model\\' . $candidate;
                if (false === class_exists($class)) {
                    continue;
                }

                $record = new $class();
                if ($record->load((string)$model->{$field})) {
                    $found = true;
                    self::assertRecordCompany($record, $companyId, 1);
                    break;
                }
            }

            if (false === $found) {
                self::deny();
            }
        }
    }

    private static function checkFormContext(int $companyId): void
    {
        if (false === self::requiresFormContext()) {
            return;
        }

        $value = (string)($_POST['multicompany_context'] ?? '');
        if ('' === $value || false === CompanyContext::validateFormContext($value)) {
            throw new KernelException('AccessDenied', Tools::trans('multicompany-stale-form'));
        }
    }

    private static function deny(): void
    {
        throw new KernelException('AccessDenied', Tools::trans('multicompany-cross-company-denied'));
    }

    private static function isApiRequest(): bool
    {
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
        $path = (string)(parse_url($uri, PHP_URL_PATH) ?? '');
        $route = rtrim((string)Tools::config('route', ''), '/');
        if ('' !== $route && str_starts_with($path, $route)) {
            $path = substr($path, strlen($route));
        }

        return str_starts_with('/' . ltrim($path, '/'), '/api');
    }

    private static function isBrowserRequestWithSession(): bool
    {
        return false === self::isApiRequest()
            && isset($_COOKIE['fsNick'], $_COOKIE['fsLogkey']);
    }

    /**
     * @param mixed $model
     */
    private static function normalizeNewCompany($model, int $companyId): void
    {
        if (false === $model->hasColumn('idempresa')) {
            return;
        }

        $value = (int)$model->idempresa;
        if ($value === $companyId) {
            return;
        }

        // an explicitly posted company is a manipulation or a stale form
        if (isset($_POST['idempresa']) && (int)$_POST['idempresa'] !== $companyId) {
            self::deny();
        }

        // otherwise it comes from a default setting: normalize to the active company
        $model->idempresa = $companyId;
    }

    private static function requiresFormContext(): bool
    {
        if (false === self::isBrowserRequestWithSession()) {
            return false;
        }

        return strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST'
            && isset($_POST['multireqtoken']);
    }
}
