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
    private const REFERENCES = [
        'Cuenta' => ['parent_idcuenta' => 'Cuenta'],
        'Subcuenta' => ['idcuenta' => 'Cuenta'],
        'FormaPago' => ['codcuentabanco' => 'CuentaBanco'],
        'FacturaCliente' => ['idfacturarect' => 'FacturaCliente'],
        'FacturaProveedor' => ['idfacturarect' => 'FacturaProveedor'],
        'ReciboCliente' => ['idfactura' => 'FacturaCliente', 'codpago' => 'FormaPago'],
        'ReciboProveedor' => ['idfactura' => 'FacturaProveedor', 'codpago' => 'FormaPago'],
        'PagoCliente' => ['codpago' => 'FormaPago'],
        'PagoProveedor' => ['codpago' => 'FormaPago'],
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

        if (self::requiresFormContext() && !self::hasValidFormContext()) {
            throw new KernelException('AccessDenied', Tools::trans('multicompany-stale-form'));
        }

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

        // A fiscal year can itself be the only ownership link.
        if ($model->hasColumn('codejercicio') && $model->getOriginal('codejercicio')) {
            CompanyScope::assertExercise((string)$model->getOriginal('codejercicio'), $companyId);
        }
    }

    private static function exerciseBelongsTo(string $code, int $companyId): bool
    {
        $exercise = new \FacturaScripts\Dinamic\Model\Ejercicio();

        return $exercise->load($code) && (int)$exercise->idempresa === $companyId;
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

        if ('Ejercicio' !== $modelName && $model->hasColumn('codejercicio') && !empty($model->codejercicio)) {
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

        if (
            in_array($modelName, ['FacturaCliente', 'FacturaProveedor', 'PagoCliente', 'PagoProveedor',
            'RegularizacionImpuesto'], true) && !empty($model->idasiento)
        ) {
            $checked = true;
            $entry = new \FacturaScripts\Dinamic\Model\Asiento();
            if (false === $entry->load((string)$model->idasiento)) {
                self::deny();
            }
            self::assertRecordCompany($entry, $companyId, $depth + 1);
            if (!empty($model->codejercicio) && $model->codejercicio !== $entry->codejercicio) {
                self::deny();
            }
        }

        if (false === $checked) {
            self::deny();
        }
    }

    /** @param mixed $model */
    private static function assertReferences($model, int $companyId): void
    {
        $name = CompanyScope::modelName($model);
        $references = self::REFERENCES[$name] ?? [];
        if ($model instanceof \FacturaScripts\Core\Model\Base\BusinessDocument) {
            $references += ['codalmacen' => 'Almacen', 'codpago' => 'FormaPago'];
        }

        foreach ($references as $field => $target) {
            $key = $model->{$field} ?? null;
            if (null === $key || '' === $key) {
                if (in_array($field, ['codalmacen', 'codpago', 'idfactura', 'idcuenta'], true)) {
                    self::deny();
                }
                continue;
            }

            $class = '\\FacturaScripts\\Dinamic\\Model\\' . $target;
            $record = new $class();
            if (false === $record->load($key)) {
                self::deny();
            }
            self::assertRecordCompany($record, $companyId, 1);
            if ('Almacen' === $target && !$record->activo && !$model->exists()) {
                self::deny();
            }
            if ('Cuenta' === $target && $record->codejercicio !== $model->codejercicio) {
                self::deny();
            }
        }

        if ('Partida' === $name) {
            $entry = new \FacturaScripts\Dinamic\Model\Asiento();
            if (!$entry->load($model->idasiento)) {
                self::deny();
            }
            self::assertAccount($entry->codejercicio, $model->idsubcuenta, $model->codsubcuenta);
            if ($model->idcontrapartida || $model->codcontrapartida) {
                self::assertAccount($entry->codejercicio, $model->idcontrapartida, $model->codcontrapartida);
            }
        } elseif ('RegularizacionImpuesto' === $name) {
            foreach (['acr', 'deu'] as $suffix) {
                $id = $model->{'idsubcuenta' . $suffix};
                $code = $model->{'codsubcuenta' . $suffix};
                if ($id || $code) {
                    self::assertAccount($model->codejercicio, $id, $code);
                }
            }
        }
    }

    private static function assertAccount(string $year, ?int $id, ?string $code): void
    {
        if (null === $code || '' === $code) {
            self::deny();
        }
        $account = \FacturaScripts\Dinamic\Model\Subcuenta::findWhere([
            \FacturaScripts\Core\Where::eq('codejercicio', $year),
            \FacturaScripts\Core\Where::eq('codsubcuenta', $code),
        ]);
        if (null === $account || ($id && (int)$account->idsubcuenta !== $id)) {
            self::deny();
        }
    }

    public static function hasValidFormContext(): bool
    {
        $value = $_POST['multicompany_context'] ?? $_SERVER['HTTP_X_MULTICOMPANY_CONTEXT'] ?? '';

        return is_string($value) && CompanyContext::validateFormContext($value);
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

        return !in_array(strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'), ['GET', 'HEAD', 'OPTIONS'], true)
            || isset($_GET['action']);
    }
}
