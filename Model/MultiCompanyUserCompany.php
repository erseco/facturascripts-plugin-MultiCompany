<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Model;

use FacturaScripts\Core\Session;
use FacturaScripts\Core\Template\ModelClass;
use FacturaScripts\Core\Template\ModelTrait;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\User;

/**
 * Explicit user-to-company assignment.
 *
 * The unique (nick, idempresa) index prevents duplicates at the database
 * level, and the model repeats the check to return a friendly message.
 */
class MultiCompanyUserCompany extends ModelClass
{
    use ModelTrait;

    /** @var string Creation timestamp. */
    public $created_at;

    /** @var int Primary key. */
    public $id;

    /** @var int Company identifier. */
    public $idempresa;

    /** @var string User nick. */
    public $nick;

    public static function primaryColumn(): string
    {
        return 'id';
    }

    public static function tableName(): string
    {
        return 'multicompany_user_company';
    }

    public function delete(): bool
    {
        if (false === self::currentUserCanManage()) {
            Tools::log()->warning('multicompany-not-allowed-manage-assignments');
            return false;
        }

        return parent::delete();
    }

    public function install(): string
    {
        // the foreign keys need both tables to exist first
        new User();
        new Empresa();

        return parent::install();
    }

    public function save(): bool
    {
        if (false === self::currentUserCanManage()) {
            Tools::log()->warning('multicompany-not-allowed-manage-assignments');
            return false;
        }

        return parent::save();
    }

    public function test(): bool
    {
        $this->nick = trim((string)$this->nick);
        $this->idempresa = (int)$this->idempresa;
        $this->created_at = $this->created_at ?: Tools::dateTime();

        if ('' === $this->nick || empty($this->idempresa)) {
            Tools::log()->warning('multicompany-assignment-incomplete');
            return false;
        }

        $user = new User();
        if (false === $user->load($this->nick)) {
            Tools::log()->warning('multicompany-assignment-unknown-user');
            return false;
        }

        $company = new Empresa();
        if (false === $company->load($this->idempresa)) {
            Tools::log()->warning('multicompany-assignment-unknown-company');
            return false;
        }

        if ($this->isDuplicate()) {
            Tools::log()->warning('multicompany-assignment-duplicate');
            return false;
        }

        return parent::test();
    }

    /**
     * Non-administrators can never change assignments, not even their own.
     * Command-line processes (no session user) are allowed so installers and
     * demo scripts can provision data.
     */
    public static function currentUserCanManage(): bool
    {
        $user = Session::user();
        if (empty($user->nick) || false === $user->exists()) {
            return true;
        }

        return (bool)$user->admin;
    }

    /** Assignments are managed from the companies tab of the user page. */
    public function url(string $type = 'auto', string $list = 'List'): string
    {
        if ('list' === $type) {
            return parent::url($type, $list);
        }
        if ('new' === $type || empty($this->nick)) {
            return 'ListUser';
        }

        return 'EditUser?code=' . rawurlencode((string)$this->nick) . '&activetab=ListMultiCompanyUserCompanySub';
    }

    private function isDuplicate(): bool
    {
        $where = [
            Where::eq('nick', $this->nick),
            Where::eq('idempresa', $this->idempresa),
        ];

        if ($this->exists()) {
            $where[] = Where::notEq('id', $this->id);
        }

        return self::count($where) > 0;
    }
}
