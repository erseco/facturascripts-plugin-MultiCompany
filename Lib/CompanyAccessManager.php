<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\User;

/**
 * Authorization policy for user-to-company access.
 *
 * Non-administrator users follow a deny-by-default rule: a company is
 * accessible only through an explicit assignment. Administrators keep the
 * native global privilege.
 */
final class CompanyAccessManager
{
    public static function canAccess($user, int $companyId): bool
    {
        if (empty($companyId) || empty($user->nick) || false === (bool)$user->enabled) {
            return false;
        }

        $company = new Empresa();
        if (false === $company->load($companyId)) {
            return false;
        }

        if ($user->admin) {
            return true;
        }

        return self::hasAssignment((string)$user->nick, $companyId);
    }

    /** @return Empresa[] */
    public static function authorizedCompanies($user): array
    {
        if (empty($user->nick) || false === (bool)$user->enabled) {
            return [];
        }

        if ($user->admin) {
            return Empresa::all([], ['nombrecorto' => 'ASC']);
        }

        $ids = self::companyIds($user);
        if (empty($ids)) {
            return [];
        }

        return Empresa::all([Where::in('idempresa', $ids)], ['nombrecorto' => 'ASC']);
    }

    /** @return int[] */
    public static function companyIds($user): array
    {
        if (empty($user->nick)) {
            return [];
        }

        $rows = \FacturaScripts\Dinamic\Model\MultiCompanyUserCompany::all(
            [Where::eq('nick', (string)$user->nick)],
            ['idempresa' => 'ASC']
        );

        return array_map(static function ($row) {
            return (int)$row->idempresa;
        }, $rows);
    }

    public static function hasAssignment(string $nick, int $companyId): bool
    {
        $rows = \FacturaScripts\Dinamic\Model\MultiCompanyUserCompany::all([
            Where::eq('nick', $nick),
            Where::eq('idempresa', $companyId),
        ]);

        return !empty($rows);
    }

    /** @return User[] */
    public static function usersWithAccess(int $companyId): array
    {
        $nics = [];
        $assignments = \FacturaScripts\Dinamic\Model\MultiCompanyUserCompany::all([
            Where::eq('idempresa', $companyId),
        ]);
        foreach ($assignments as $row) {
            $nics[] = $row->nick;
        }

        return empty($nics) ? [] : User::all([Where::in('nick', $nics)], ['nick' => 'ASC']);
    }
}
