<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Extension\Model;

use Closure;
use FacturaScripts\Core\Tools;
use FacturaScripts\Dinamic\Model\AttachedFile;
use FacturaScripts\Plugins\MultiCompany\Lib\ColorHelper;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyLogoStorage;

/**
 * Validation of the branding fields stored on Empresa.
 */
class Empresa
{
    public function delete(): Closure
    {
        return $this->save();
    }

    public function save(): Closure
    {
        return function () {
            CompanyLogoStorage::prune();
            return true;
        };
    }

    public function test(): Closure
    {
        return function () {
            if (null !== $this->mc_color && '' !== $this->mc_color) {
                if (false === ColorHelper::isValid($this->mc_color)) {
                    Tools::log()->warning('multicompany-invalid-color');
                    return false;
                }
                $this->mc_color = strtolower((string)$this->mc_color);
            }

            $logoId = (int)($this->mc_idlogo ?? 0);
            if (empty($logoId)) {
                $this->mc_idlogo = null;
                return true;
            }

            $file = new AttachedFile();
            if (false === $file->load($logoId)) {
                Tools::log()->warning('multicompany-invalid-logo');
                return false;
            }

            if (null === CompanyLogoStorage::decode($file)) {
                Tools::log()->warning('multicompany-invalid-logo');
                return false;
            }

            return true;
        };
    }
}
