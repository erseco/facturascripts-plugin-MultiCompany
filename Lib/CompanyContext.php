<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

use FacturaScripts\Core\DbQuery;
use FacturaScripts\Core\Tools;

/**
 * Request-scoped company context.
 *
 * The active company comes from a signed session cookie, never from the
 * persisted User::idempresa preference. Every request revalidates the token
 * signature and the user's current company assignments against the database,
 * so a revoked permission stops working immediately.
 */
final class CompanyContext
{
    public const COOKIE_NAME = 'fsMultiCompany';

    /** @var array{company: int, nick: string, admin: bool}|null */
    private static $current;

    /** @var array{nick: string, admin: bool}|null */
    private static $authenticated;

    /** @var bool */
    private static $resolved = false;

    /** @var array{company: int, nick: string, admin: bool}|null */
    private static $testing;

    /** @var bool */
    private static $bypass = false;

    public static function companyId(): ?int
    {
        return self::get()['company'] ?? null;
    }

    public static function cookiePath(): string
    {
        $route = (string)Tools::config('route', '/');
        return '' === $route ? '/' : $route;
    }

    public static function get(): ?array
    {
        if (self::$bypass) {
            return null;
        }

        self::resolve();
        return self::$current;
    }

    public static function isAdmin(): bool
    {
        self::resolve();
        return (bool)(self::$authenticated['admin'] ?? self::$current['admin'] ?? false);
    }

    public static function isAuthenticated(): bool
    {
        self::resolve();
        return self::$authenticated !== null;
    }

    public static function nick(): ?string
    {
        self::resolve();
        return self::$current['nick'] ?? self::$authenticated['nick'] ?? null;
    }

    public static function reset(): void
    {
        self::$current = null;
        self::$authenticated = null;
        self::$resolved = false;
        self::$testing = null;
    }

    /**
     * Applies the selected company to a User instance in memory.
     *
     * The instance keeps the database value so it can be restored before
     * saving: the selection is request state and must never be persisted.
     */
    public static function applyToUser($user): void
    {
        $current = self::get();
        if (null === $current || $user->nick !== $current['nick']) {
            return;
        }

        if (method_exists($user, 'applyCompanyContext')) {
            $user->applyCompanyContext($current['company']);
        }
    }

    /** Explicitly marks the company as selected, as the selection controller does after validation. */
    public static function select(int $companyId, string $nick, bool $admin): void
    {
        self::$resolved = true;
        self::$authenticated = ['nick' => $nick, 'admin' => $admin];
        self::$current = ['company' => $companyId, 'nick' => $nick, 'admin' => $admin];
    }

    /** @param array{company: int, nick: string, admin: bool}|null $context */
    public static function setForTesting(?array $context): void
    {
        self::$testing = $context;
        self::$resolved = false;
    }

    /**
     * Runs maintenance code without a company context (demo provisioning,
     * for example, which creates records for several companies at once).
     *
     * @return mixed
     */
    public static function withoutContext(callable $callback)
    {
        self::$bypass = true;
        try {
            return $callback();
        } finally {
            self::$bypass = false;
        }
    }

    private static function resolve(): void
    {
        if (self::$resolved) {
            return;
        }
        self::$resolved = true;

        if (null !== self::$testing) {
            self::$current = self::$testing;
            self::$authenticated = null === self::$testing ? null : [
                'nick' => self::$testing['nick'],
                'admin' => self::$testing['admin'],
            ];
            return;
        }

        $nick = (string)($_COOKIE['fsNick'] ?? '');
        $logKey = (string)($_COOKIE['fsLogkey'] ?? '');
        if ('' === $nick || '' === $logKey || false === PluginState::isInstalled()) {
            return;
        }

        $user = DbQuery::table('users')
            ->select('nick,admin,enabled,logkey')
            ->whereEq('nick', $nick)
            ->first();
        if (empty($user) || empty($user['enabled']) || false === hash_equals((string)$user['logkey'], $logKey)) {
            return;
        }

        self::$authenticated = ['nick' => $nick, 'admin' => (bool)$user['admin']];

        $token = (string)($_COOKIE[self::COOKIE_NAME] ?? '');
        if ('' === $token) {
            return;
        }

        $companyId = SelectionToken::validate($token, $nick, (string)$user['logkey']);
        if (null === $companyId) {
            return;
        }

        $company = DbQuery::table('empresas')->whereEq('idempresa', $companyId)->first();
        if (empty($company)) {
            return;
        }

        if (empty($user['admin']) && false === self::hasAssignment($nick, $companyId)) {
            return;
        }

        self::$current = ['company' => $companyId, 'nick' => $nick, 'admin' => (bool)$user['admin']];
    }

    private static function hasAssignment(string $nick, int $companyId): bool
    {
        $row = DbQuery::table('multicompany_user_company')
            ->whereEq('nick', $nick)
            ->whereEq('idempresa', $companyId)
            ->first();

        return !empty($row);
    }
}
