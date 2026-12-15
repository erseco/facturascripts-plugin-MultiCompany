<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Model;

use FacturaScripts\Core\Model\User as CoreUser;
use FacturaScripts\Core\Session;
use FacturaScripts\Core\Tools;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyAccessManager;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;

/**
 * User model that exposes the company selected for the current browser
 * session without persisting it.
 *
 * FacturaScripts reads User::idempresa of the authenticated user to resolve
 * the active company. The plugin replaces that value in memory on the
 * instance loaded by the authentication, the first User of the request.
 * Other instances, like the one of the user edit form, keep the stored
 * preference.
 *
 * When saving, a value still equal to the active company is request state
 * and the stored preference is written instead; any other value is an
 * explicit new preference and is stored. A model extension cannot do this:
 * the core has no hook after load().
 */
class User extends CoreUser
{
    /** @var int|null */
    private $multicompanyActive;

    /** @var int|null */
    private $multicompanyStored;

    public function applyCompanyContext(int $companyId): void
    {
        if (null !== $this->multicompanyActive) {
            return;
        }

        $this->multicompanyStored = $this->idempresa;
        $this->multicompanyActive = $companyId;
        $this->idempresa = $companyId;
    }

    public function clear(): void
    {
        $this->multicompanyActive = null;
        $this->multicompanyStored = null;
        parent::clear();
    }

    public function load($code): bool
    {
        $result = parent::load($code);
        if ($result && null === Session::get('user')) {
            CompanyContext::applyToUser($this);
        }

        return $result;
    }

    public function save(): bool
    {
        return $this->withoutCompanyContext(function () {
            return parent::save();
        });
    }

    public function test(): bool
    {
        // a restricted user can only prefer one of the companies assigned to them
        $original = $this->getOriginal('idempresa');
        if (
            $this->exists() && !$this->admin && !empty($this->idempresa)
            && (string)$original !== (string)$this->idempresa
            && false === CompanyAccessManager::canAccess($this, (int)$this->idempresa)
        ) {
            Tools::log()->warning('multicompany-company-not-allowed');
            return false;
        }

        return parent::test();
    }

    public function update(array $values): bool
    {
        return $this->withoutCompanyContext(function () use ($values) {
            return parent::update($values);
        });
    }

    private function withoutCompanyContext(callable $callback): bool
    {
        if (null === $this->multicompanyActive) {
            return $callback();
        }

        $explicit = (int)$this->idempresa !== $this->multicompanyActive;
        if (false === $explicit) {
            $this->idempresa = $this->multicompanyStored;
        }

        try {
            $result = $callback();
            if ($result) {
                $this->multicompanyStored = $this->idempresa;
            }

            return $result;
        } finally {
            $this->idempresa = $this->multicompanyActive;
        }
    }
}
