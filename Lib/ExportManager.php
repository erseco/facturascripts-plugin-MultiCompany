<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\Lib\ExportManager as CoreExportManager;
use FacturaScripts\Dinamic\Model\FormatoDocumento;

/**
 * Print formats belong to a company (title, footer text, logo). The export
 * menu of every page lists them all; in a company context it offers, and
 * applies, only the active company's formats.
 */
class ExportManager extends CoreExportManager
{
    public function getFormats($model): array
    {
        $companyId = CompanyContext::companyId();
        $formats = parent::getFormats($model);
        if (null === $companyId) {
            return $formats;
        }

        return array_values(array_filter($formats, static fn ($format) => (int)$format->idempresa === $companyId));
    }

    public function newDoc(string $option, string $title = '', int $format = 0, string $lang = ''): void
    {
        $companyId = CompanyContext::companyId();
        if (null !== $companyId && $format > 0) {
            $record = new FormatoDocumento();
            if (false === $record->load($format) || (int)$record->idempresa !== $companyId) {
                $format = 0;
            }
        }

        parent::newDoc($option, $title, $format, $lang);
    }
}
