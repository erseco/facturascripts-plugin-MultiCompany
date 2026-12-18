<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Adapted from FacturaScripts AjaxForms, Copyright (C) 2021-2026 Carlos Garcia Gomez <carlos@facturascripts.com>
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib\AjaxForms;

use FacturaScripts\Core\Base\ControllerPermissions;
use FacturaScripts\Core\Lib\AjaxForms\SalesModalHTML as CoreSalesModalHTML;
use FacturaScripts\Core\Model\User;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Cliente;
use FacturaScripts\Dinamic\Model\RoleAccess;

class SalesModalHTML extends CoreSalesModalHTML
{
    use CatalogProducts;

    private const PURCHASE = false;

    /** The native recent list uses a user-only cache. Keep its owner rules without sharing cache across companies. */
    protected static function getClientes(User $user, ControllerPermissions $permissions): array
    {
        $where = [Where::isNull('fechabaja')];
        if ($permissions->onlyOwnerData) {
            $access = RoleAccess::allFromUser($user->nick, 'EditCliente');
            if (!array_filter($access, static fn ($rule) => false === $rule->onlyownerdata)) {
                $where[] = Where::eq('codagente', $user->codagente);
                $where[] = Where::isNotNull('codagente');
            }
        }

        return Cliente::all($where, ['fechaalta' => 'DESC', 'LOWER(nombre)' => 'ASC'], 0, 50);
    }

    protected static function modalClientes(string $url): string
    {
        return Cliente::inCatalogDialog(static fn () => parent::modalClientes($url));
    }
}
