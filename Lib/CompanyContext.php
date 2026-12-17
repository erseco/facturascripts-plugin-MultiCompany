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

    /** @var array{nick: string, admin: bool}|null */
    private static $authenticated;

    /** @var int */
    private static $bypassDepth = 0;

    /** @var array{company: int, nick: string, admin: bool, generation: string}|null */
    private static $current;

    /** @var string|null */
    private static $failure;

    /** @var bool */
    private static $resolved = false;

    /** @var array{company: int, nick: string, admin: bool, generation?: string}|null */
    private static $testing;

    public static function clearCookie(?bool $secure = null): void
    {
        if (headers_sent()) {
            return;
        }

        setcookie(self::COOKIE_NAME, '', [
            'expires' => time() - 3600,
            'path' => self::cookiePath(),
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => $secure ?? self::isSecureRequest(),
        ]);
    }

    public static function companyId(): ?int
    {
        return self::get()['company'] ?? null;
    }

    public static function cookiePath(): string
    {
        $route = (string)Tools::config('route', '/');
        return '' === $route ? '/' : $route;
    }

    public static function failure(): ?string
    {
        self::resolve();
        return self::$failure;
    }

    public static function generation(): ?string
    {
        return self::get()['generation'] ?? null;
    }

    public static function get(): ?array
    {
        if (self::$bypassDepth > 0) {
            return null;
        }

        self::resolve();
        return self::$current;
    }

    public static function hasSelection(): bool
    {
        return null !== self::companyId();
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

    public static function isSecureRequest(): bool
    {
        return isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    }

    public static function nick(): ?string
    {
        self::resolve();
        return self::$current['nick'] ?? self::$authenticated['nick'] ?? null;
    }

    public static function reset(): void
    {
        self::$authenticated = null;
        self::$bypassDepth = 0;
        self::$current = null;
        self::$failure = null;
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
    public static function select(int $companyId, string $nick, bool $admin, string $generation = ''): void
    {
        self::$resolved = true;
        self::$failure = null;
        self::$authenticated = ['nick' => $nick, 'admin' => $admin];
        self::$current = [
            'company' => $companyId,
            'nick' => $nick,
            'admin' => $admin,
            'generation' => '' === $generation ? 'test' : $generation,
        ];
    }

    /** @param array{company: int, nick: string, admin: bool, generation?: string}|null $context */
    public static function setForTesting(?array $context): void
    {
        if (null !== $context) {
            $context['generation'] = $context['generation'] ?? 'test';
        }

        self::$testing = $context;
        self::$resolved = false;
        self::$failure = null;
    }

    public static function storeToken(string $token, ?bool $secure = null): void
    {
        if (headers_sent()) {
            return;
        }

        setcookie(self::COOKIE_NAME, $token, [
            'expires' => 0,
            'path' => self::cookiePath(),
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => $secure ?? self::isSecureRequest(),
        ]);
    }

    /**
     * Unattended requests (the web cron) never take the company of the
     * browser session that happens to call them: they run without context,
     * as from the command line.
     */
    public static function detach(): void
    {
        self::$resolved = true;
        self::$authenticated = null;
        self::$current = null;
        self::$failure = null;
    }

    /**
     * Runs a task (a scheduled job, a worker) in an explicit company: new
     * records take that company's defaults and the write guards refuse any
     * other company's records, as in the web. The previous context comes
     * back afterwards, also when the task throws. The company must exist:
     * there is no fallback to another one.
     *
     * Privileged and server-side only: the task runs as an administrator of
     * that company and no user is checked. Never pass it a company that comes
     * from a request, and never call it from a web controller. It does not
     * scope reads (Model::all(), DbQuery, raw SQL) nor what other plugins do.
     *
     * @return mixed
     */
    public static function runFor(int $companyId, callable $task)
    {
        if (empty(DbQuery::table('empresas')->whereEq('idempresa', $companyId)->first())) {
            throw new \InvalidArgumentException('multicompany-unknown-company');
        }

        $saved = [self::$authenticated, self::$bypassDepth, self::$current, self::$failure, self::$resolved];
        self::$authenticated = ['nick' => '', 'admin' => true];
        self::$bypassDepth = 0;
        self::$current = ['company' => $companyId, 'nick' => '', 'admin' => true, 'generation' => 'task'];
        self::$failure = null;
        self::$resolved = true;
        try {
            return $task();
        } finally {
            [self::$authenticated, self::$bypassDepth, self::$current, self::$failure, self::$resolved] = $saved;
        }
    }

    /**
     * Runs maintenance code without a company context (demo provisioning,
     * for example, which creates records for several companies at once).
     * Nested calls restore the previous bypass state.
     *
     * @return mixed
     */
    public static function withoutContext(callable $callback)
    {
        self::$bypassDepth++;
        try {
            return $callback();
        } finally {
            self::$bypassDepth--;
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
            self::$authenticated = [
                'nick' => self::$testing['nick'],
                'admin' => self::$testing['admin'],
            ];
            return;
        }

        $nick = (string)($_COOKIE['fsNick'] ?? '');
        $logKey = (string)($_COOKIE['fsLogkey'] ?? '');
        if ('' === $nick || '' === $logKey) {
            return;
        }

        try {
            $user = DbQuery::table('users')
                ->select('nick,admin,enabled,logkey')
                ->whereEq('nick', $nick)
                ->first();
            if (empty($user) || empty($user['enabled']) || false === hash_equals((string)$user['logkey'], $logKey)) {
                return;
            }

            self::$authenticated = ['nick' => $nick, 'admin' => (bool)$user['admin']];

            // without the assignment table no company selection can be trusted
            if (false === PluginState::isInstalled()) {
                return;
            }

            $token = (string)($_COOKIE[self::COOKIE_NAME] ?? '');
            if ('' === $token) {
                return;
            }

            $selection = SelectionToken::validate($token, $nick, (string)$user['logkey']);
            if (null === $selection) {
                return;
            }

            $company = DbQuery::table('empresas')
                ->whereEq('idempresa', $selection['company'])
                ->first();
            if (empty($company)) {
                return;
            }

            if (empty($user['admin']) && false === self::hasAssignment($nick, $selection['company'])) {
                return;
            }

            self::$current = [
                'company' => $selection['company'],
                'nick' => $nick,
                'admin' => (bool)$user['admin'],
                'generation' => $selection['generation'],
            ];
        } catch (\Throwable $exception) {
            // Never continue as if the user had no company restrictions.
            self::$failure = 'multicompany-context-unavailable';
            self::$current = null;
            self::$authenticated = null;
            Tools::log()->critical('multicompany-context-unavailable');
        }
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
