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
    private const NATIVE_ACTIONS = [
        'add-customer', 'add-file', 'add-image', 'add-product', 'approve-document',
        'approve-document-same-date', 'autocomplete', 'bottom', 'cancel',
        'change-password', 'check-cifnif', 'check-vies', 'ciudades', 'claim-install', 'clear-filters',
        'close-exercise', 'convert-into-customer', 'convert-into-supplier', 'crearAlbaranCliente',
        'crearAlbaranProveedor', 'crearFacturaCliente', 'crearFacturaProveedor', 'crearPedidoCliente',
        'crearPedidoProveedor', 'crearPresupuestoCliente', 'crearPresupuestoProveedor', 'datalist',
        'delete', 'delete-crash-files', 'delete-doc', 'delete-document', 'delete-file', 'delete-filter',
        'delete-image', 'delete-logs', 'delete-multi', 'delete-ok', 'disable', 'disable-beta',
        'disable-cronjob', 'disable-notification', 'disable-obsolete', 'disable-plugins', 'docfiles',
        'dot-accounting-off', 'dot-accounting-on', 'download', 'edit', 'edit-file', 'editarAlbaranCliente',
        'editarAlbaranProveedor', 'editarFacturaCliente', 'editarFacturaProveedor', 'editarPedidoCliente',
        'editarPedidoProveedor', 'editarPresupuestoCliente', 'editarPresupuestoProveedor', 'enable',
        'enable-cronjob', 'enable-notification', 'export', 'export-accounting', 'exportarAlbaranCliente',
        'exportarAlbaranProveedor', 'exportarFacturaCliente', 'exportarFacturaProveedor',
        'exportarPedidoCliente', 'exportarPedidoProveedor', 'exportarPresupuestoCliente',
        'exportarPresupuestoProveedor', 'find-subaccount', 'find-zip-code', 'generate-accounting',
        'generate-accounting-entries', 'generate-receipts', 'generate-subaccount', 'getHtml', 'group-document',
        'import', 'import-accounting', 'insert', 'js', 'ledger', 'left-bottom', 'load', 'lock-doc',
        'lock-entries', 'lock-invoice', 'look-for-gaps', 'login', 'logout', 'megasearch', 'new-line',
        'new-refund', 'open-exercise', 'paid', 'pay-invoice', 'pay-receipt', 'post-update', 'preload',
        'recalculate', 'refunds', 'register', 'remove', 'remove-customer', 'remove-product', 'renumber',
        'restore-special', 'restore-zip-codes', 'rm-line', 'save',
        'save-doc', 'save-filter', 'save-ok', 'select', 'send', 'send-crash-files', 'setcustomerrate',
        'setgrouprate', 'sort-files', 'sort-images', 'step1', 'step2', 'step3', 'testmail', 'top',
        'two-factor-disable', 'two-factor-enable', 'two-factor-validation', 'two-factor-verify', 'unlink',
        'unlink-file', 'unlock-doc', 'unsetcustomerrate', 'unsetgrouprate', 'update', 'upload',
        'widget-library-search', 'widget-library-upload', 'widget-subcuenta-search', 'widget-variante-search',
    ];

    /** @var array<string, string[]> */
    private static $declared;

    public static function isAllowed(string $controller, string $action): bool
    {
        if ('' === $action || in_array($action, self::NATIVE_ACTIONS, true)) {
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
