<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\Plugins;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\FormatoDocumento;

/**
 * Company boundary for controller actions.
 *
 * Native permissions decide whether a role may run an action. This class only
 * adds what the core cannot know: the company that the request is about.
 *
 * - Core controllers keep their native actions. Their writes go through the
 *   model guards and their reads through the scoped views; the few inputs
 *   that reach raw SQL or another record (a fiscal year, a print format) are
 *   checked against the active company here.
 * - A few native actions run their own queries over every company and offer
 *   no extension point to scope them: they stay reserved to administrators,
 *   whose writes are still refused outside the active company.
 * - Administrators keep every action, as in the core.
 * - For other users, third-party controllers get the generic actions of the
 *   native base controllers; any other action must be declared in multicompany.json:
 *   {"actions": {"EditFoo": ["my-action"], "*": ["shared-action"]}}
 */
final class ActionPolicy
{
    /** Actions provided by the native base controllers (ExtendedController, AjaxForms). */
    private const GENERIC_ACTIONS = [
        'add-product', 'approve-document', 'approve-document-same-date', 'autocomplete', 'autocomplete-product',
        'check-cifnif', 'check-vies', 'clear-filters', 'create-customer', 'create-product', 'create-supplier',
        'datalist', 'delete', 'delete-doc', 'delete-document', 'delete-filter', 'delete-ok', 'edit', 'export',
        'fast-line', 'fast-product', 'find-city', 'find-customer', 'find-customer-list', 'find-product',
        'find-supplier', 'find-supplier-list', 'find-zip-code', 'group-document',
        'insert', 'lock-invoice', 'megasearch', 'new-line', 'pay-invoice', 'pay-receipt', 'recalculate',
        'recalculate-line', 'rm-line', 'save', 'save-doc', 'save-filter', 'save-ok', 'save-paid', 'save-status',
        'select', 'set-customer', 'set-supplier', 'check-numproveedor', 'widget-subcuenta-search',
        'widget-variante-search',
    ];

    /**
     * Actions that work on data of every company and cannot be scoped from a plugin:
     * - the global attachment library;
     * - generate-accounting-entries: takes the pending invoices of every company;
     * - look-for-gaps: lists the numbering gaps of every company's sequences;
     * - update-docs-address: rewrites the documents of a shared customer in every company.
     */
    public const ADMIN_ACTIONS = [
        'add-file', 'delete-file', 'edit-file', 'generate-accounting-entries', 'look-for-gaps', 'sort-files',
        'unlink-file', 'update-docs-address', 'widget-library-search', 'widget-library-upload',
    ];

    /** Request inputs that name a company-owned record: input => model whose company is checked. */
    private const COMPANY_INPUTS = [
        'codejercicio' => Ejercicio::class,
        'exercise' => Ejercicio::class,
        'idformat' => FormatoDocumento::class,
    ];

    /** @var array<string, string[]>|null */
    private static $declared;

    public static function isAllowed(
        string $controller,
        string $action,
        string $method = 'POST',
        bool $admin = false
    ): bool {
        if (false === in_array($method, ['GET', 'HEAD', 'POST'], true)) {
            return false;
        }
        // administrators keep every native action; their writes are still guarded by company
        if ('' === $action || $admin) {
            return true;
        }
        if (in_array($action, self::ADMIN_ACTIONS, true)) {
            return false;
        }
        if (self::isNativeController($controller) || in_array($action, self::GENERIC_ACTIONS, true)) {
            return true;
        }

        $declared = self::declarations();

        return in_array($action, $declared[$controller] ?? [], true)
            || in_array($action, $declared['*'] ?? [], true);
    }

    /**
     * Checks the request inputs that point to company-owned records.
     *
     * @param array<string, mixed> $input
     */
    public static function inputsBelongTo(array $input, int $companyId): bool
    {
        $company = $input['idempresa'] ?? '';
        if (false === is_scalar($company) || ('' !== $company && (string)$company !== (string)$companyId)) {
            return false;
        }

        foreach (self::COMPANY_INPUTS as $name => $class) {
            $value = $input[$name] ?? '';
            if ('' === $value || null === $value) {
                continue;
            }
            if (false === is_scalar($value)) {
                return false;
            }

            $record = new $class();
            if ($record->load($value)) {
                if ((int)$record->idempresa !== $companyId) {
                    return false;
                }
                continue;
            }
            // the code of a fiscal year being created does not exist yet
            if ('codejercicio' !== $name || 'insert' !== ($input['action'] ?? '')) {
                return false;
            }
        }

        return true;
    }

    /**
     * Two native administrator actions change documents of every company at once.
     * They are stopped before running when they would reach another company, so
     * they never stop half-way on the write guard.
     *
     * @param array<string, mixed> $input
     */
    public static function spansOtherCompanies(string $action, array $input, int $companyId): bool
    {
        $elsewhere = Where::notEq('idempresa', $companyId);
        switch ($action) {
            case 'generate-accounting-entries':
                // the native action takes the pending invoices of the active tab's model
                $tab = (string)($input['activetab'] ?? '');
                $invoices = ['ListFacturaCliente' => 'FacturaCliente', 'ListFacturaProveedor' => 'FacturaProveedor'];
                if (false === isset($invoices[$tab])) {
                    return false;
                }
                $class = '\\FacturaScripts\\Dinamic\\Model\\' . $invoices[$tab];
                return $class::count([
                    Where::isNull('idasiento'), Where::gt('fecha', Tools::date('-1 year')),
                    Where::notEq('total', 0), $elsewhere,
                ]) > 0;

            case 'update-docs-address':
                foreach (['AlbaranCliente', 'FacturaCliente', 'PedidoCliente', 'PresupuestoCliente'] as $name) {
                    $class = '\\FacturaScripts\\Dinamic\\Model\\' . $name;
                    $documents = $class::count([
                        Where::eq('codcliente', (string)($input['codcliente'] ?? '')),
                        Where::eq('idcontactofact', (int)($input['idcontacto'] ?? 0)),
                        Where::eq('editable', true), $elsewhere,
                    ]);
                    if ($documents > 0) {
                        return true;
                    }
                }
        }

        return false;
    }

    private static function isNativeController(string $controller): bool
    {
        return 1 === preg_match('/^[A-Za-z0-9_]+$/D', $controller)
            && (is_file(FS_FOLDER . '/Core/Controller/' . $controller . '.php')
                || is_file(__DIR__ . '/../Controller/' . $controller . '.php'));
    }

    /** @return array<string, string[]> */
    private static function declarations(): array
    {
        if (null !== self::$declared) {
            return self::$declared;
        }

        self::$declared = [];
        foreach (Plugins::enabled() as $pluginName) {
            $file = FS_FOLDER . '/Plugins/' . $pluginName . '/multicompany.json';
            if (false === is_file($file)) {
                continue;
            }

            $data = json_decode((string)file_get_contents($file), true);
            foreach ((array)($data['actions'] ?? []) as $controller => $actions) {
                if (false === is_string($controller) || false === is_array($actions)) {
                    continue;
                }
                foreach ($actions as $action) {
                    if (is_string($action) && '' !== $action) {
                        self::$declared[$controller][] = $action;
                    }
                }
            }
        }

        return self::$declared;
    }
}
