<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Model;

use FacturaScripts\Core\Model\User as CoreUser;
use FacturaScripts\Plugins\MultiCompany\Lib\CompanyContext;

/**
 * User model that exposes the company selected for the current browser
 * session without persisting it.
 *
 * FacturaScripts reads User::idempresa to resolve the active company. The
 * plugin replaces that value in memory after loading the authenticated user,
 * and restores the database value before any save, so two sessions of the
 * same user never overwrite each other's company and the stored preference
 * never becomes proof of an explicit selection.
 */
class User extends CoreUser
{
    /** @var bool */
    private $multicompanyApplied = false;

    /** @var int|null */
    private $multicompanyOriginalCompany;

    public function applyCompanyContext(int $companyId): void
    {
        if ($this->multicompanyApplied) {
            return;
        }

        $this->multicompanyOriginalCompany = $this->idempresa;
        $this->idempresa = $companyId;
        $this->multicompanyApplied = true;
    }

    public function clear(): void
    {
        $this->multicompanyApplied = false;
        $this->multicompanyOriginalCompany = null;
        parent::clear();
    }

    public function load($code): bool
    {
        $result = parent::load($code);
        if ($result) {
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

    public function update(array $values): bool
    {
        return $this->withoutCompanyContext(function () use ($values) {
            return parent::update($values);
        });
    }

    private function withoutCompanyContext(callable $callback): bool
    {
        if (false === $this->multicompanyApplied) {
            return $callback();
        }

        $applied = $this->idempresa;
        $this->idempresa = $this->multicompanyOriginalCompany;
        try {
            return $callback();
        } finally {
            $this->idempresa = $applied;
        }
    }
}
