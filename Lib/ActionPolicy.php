<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\Plugins;

/**
 * Explicit allowlist of controller actions for restricted users.
 *
 * The list is the set of actions handled by the native controllers. Plugin
 * actions must be declared in a multicompany.json file:
 *
 *   {"actions": {"EditCliente": ["my-action"], "*": ["shared-action"]}}
 */
final class ActionPolicy
{
    private const DOCUMENT_ACTIONS = [
        'autocomplete-product', 'add-product', 'fast-line', 'fast-product', 'new-line', 'recalculate',
        'rm-line', 'find-product', 'find-city', 'find-zip-code', 'recalculate-line', 'save-doc', 'save-status',
    ];

    private const OPERATIONS = [
        'EditAsiento' => ['find-subaccount', 'new-line', 'recalculate', 'rm-line', 'save-doc'],
        'EditSubcuenta' => ['ledger'],
        'EditFacturaCliente' => ['generate-accounting', 'generate-receipts', 'save-paid'],
        'EditFacturaProveedor' => ['generate-accounting', 'generate-receipts', 'save-paid'],
    ];

    /** @var array<string, string[]> */
    private static $declared;

    public static function isAllowed(string $controller, string $action, string $method = 'POST'): bool
    {
        if (!in_array($method, ['GET', 'POST'], true)) {
            return false;
        }
        if ('' === $action) {
            return true;
        }
        if ('GET' === $method) {
            if ('export' === $action) {
                if (in_array($controller, ['EditFacturaCliente', 'EditFacturaProveedor'], true)) {
                    return true;
                }

                return in_array($action, self::declarations()[$controller] ?? [], true);
            }
            return in_array($action, ['save-ok', 'delete-ok'], true);
        }
        if (in_array($action, self::OPERATIONS[$controller] ?? [], true)) {
            return true;
        }
        if (preg_match('/^Edit(Factura|Albaran|Pedido|Presupuesto)(Cliente|Proveedor)$/D', $controller, $match)) {
            $party = 'Cliente' === $match[2] ? 'customer' : 'supplier';
            if (
                in_array($action, self::DOCUMENT_ACTIONS, true)
                || in_array($action, ['find-' . $party, 'find-' . $party . '-list', 'set-' . $party], true)
            ) {
                return true;
            }
        }
        if (
            in_array($controller, ['ListFacturaCliente', 'ListFacturaProveedor', 'ListAsiento'], true)
            && in_array($action, ['export', 'clear-filters'], true)
        ) {
            return true;
        }
        if (
            in_array($action, ['edit', 'insert', 'save'], true)
            && in_array($controller, ['EditUser', 'EditAlmacen', 'EditAsiento', 'EditCuenta', 'EditSubcuenta',
                'EditEjercicio', 'EditFormaPago', 'EditCuentaBanco', 'EditFacturaCliente', 'EditFacturaProveedor',
                'EditReciboCliente', 'EditReciboProveedor', 'EditProveedor'], true)
        ) {
            return true;
        }

        $declared = self::declarations();

        return in_array($action, $declared[$controller] ?? [], true)
            || in_array($action, $declared['*'] ?? [], true);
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
