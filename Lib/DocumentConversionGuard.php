<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use Closure;
use FacturaScripts\Core\KernelException;
use FacturaScripts\Core\Tools;

/**
 * Prevents converting a document from another company into the active one.
 *
 * BusinessDocumentGenerator copies lines and customer data from the source
 * document, so validating only the destination record would still leak data
 * across companies.
 */
final class DocumentConversionGuard
{
    public function generateBefore(): Closure
    {
        return function ($prototype) {
            $companyId = CompanyContext::companyId();
            if (null === $companyId || empty($prototype->idempresa)) {
                return true;
            }

            if ((int)$prototype->idempresa !== $companyId) {
                throw new KernelException('AccessDenied', Tools::trans('multicompany-cross-company-denied'));
            }

            return true;
        };
    }
}
