<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Dinamic\Model\Empresa;

/**
 * Authorized companies ready to be rendered by the selection page and the
 * global switcher.
 */
final class CompanyCatalog
{
    /** @return array<int, array<string, mixed>> */
    public static function forUser($user): array
    {
        $items = [];
        foreach (CompanyAccessManager::authorizedCompanies($user) as $company) {
            $items[] = self::item($company, CompanyContext::companyId());
        }

        return $items;
    }

    /** @return array<string, mixed> */
    public static function item(Empresa $company, ?int $selectedId = null): array
    {
        $branding = CompanyBranding::forCompany($company);

        return array_merge($branding->toArray(), [
            'selected' => $selectedId === (int)$company->idempresa,
            'shortName' => $company->nombrecorto ?: $company->nombre,
        ]);
    }

    public static function selectedCompany(): ?Empresa
    {
        $companyId = CompanyContext::companyId();
        if (null === $companyId) {
            return null;
        }

        $company = new Empresa();
        return $company->load($companyId) ? $company : null;
    }
}
