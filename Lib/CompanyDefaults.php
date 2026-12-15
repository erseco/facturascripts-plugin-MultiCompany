<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\Tools;
use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\FormaPago;

/** Apply defaults after the core has cleared a new business document. */
trait CompanyDefaults
{
    public function clear(): void
    {
        parent::clear();
        $company = CompanyContext::companyId();
        if (null === $company) {
            return;
        }

        $this->idempresa = $company;
        $this->codalmacen = $this->companyDefault(Almacen::class, 'codalmacen', $company);
        $this->codpago = $this->companyDefault(FormaPago::class, 'codpago', $company);
    }

    public function setAuthor($user): bool
    {
        $warehouse = $this->codalmacen;
        $result = parent::setAuthor($user);
        $company = CompanyContext::companyId();
        if (null !== $company) {
            $this->idempresa = $company;
            if ($this->codalmacen !== $warehouse) {
                $selected = Almacen::find($this->codalmacen);
                if (!$selected || !$selected->activo || (int)$selected->idempresa !== $company) {
                    $this->codalmacen = $warehouse;
                }
            }
        }

        return $result;
    }

    public function setSubject($subject): bool
    {
        $payment = $this->codpago;
        $result = parent::setSubject($subject);
        $company = CompanyContext::companyId();
        if (
            null !== $company && $this->codpago
            && (int) (FormaPago::find($this->codpago)->idempresa ?? 0) !== $company
        ) {
            $this->codpago = $payment;
        }

        return $result;
    }

    private function companyDefault(string $class, string $key, int $company): ?string
    {
        $preferred = Tools::config('multicompany_' . $key . '_' . $company, Tools::settings('default', $key));
        $rows = $class::allWhereEq('idempresa', $company);
        if (Almacen::class === $class) {
            $rows = array_values(array_filter($rows, static fn ($row) => $row->activo));
        }
        foreach ($rows as $row) {
            if ($row->{$key} === $preferred) {
                return $preferred;
            }
        }

        if (1 === count($rows)) {
            return $rows[0]->{$key};
        }

        return null;
    }
}
