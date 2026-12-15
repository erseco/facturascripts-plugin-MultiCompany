<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use Closure;

/**
 * Model extension attached to every deployed model.
 *
 * It delegates the decision to CompanyWritePolicy so the same rules apply to
 * controllers, API resources, imports and any plugin that saves a model.
 */
final class CompanyWriteGuard
{
    public function deleteBefore(): Closure
    {
        return function () {
            return CompanyWritePolicy::check($this);
        };
    }

    public function saveBefore(): Closure
    {
        return function () {
            return CompanyWritePolicy::check($this);
        };
    }

    public function updateBefore(): Closure
    {
        return function () {
            // Core updateBefore receives no proposed values. Only save() can validate them.
            return CompanyWritePolicy::check($this) && null === CompanyContext::companyId();
        };
    }
}
