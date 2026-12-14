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
 * Request gate executed from Init before the kernel dispatches a controller.
 *
 * It forces an explicit company selection for every authenticated browser
 * session, keeps restricted users inside controllers that are company-aware,
 * and refuses API access for non-administrator keys because the core API has
 * no company-context parameter.
 */
final class CompanyGate
{
    /** Paths that must keep working without a company selection. */
    private const EXEMPT_PREFIXES = [
        '/Core/Assets/',
        '/Dinamic/Assets/',
        '/MyFiles/',
        '/Plugins/',
        '/api',
        '/cron',
        '/deploy',
        '/login',
        '/node_modules/',
        '/SelectCompany',
        '/Updater',
    ];

    /** Controllers an administrator can use before selecting a company. */
    private const ADMIN_RECOVERY_CONTROLLERS = [
        'AdminPlugins',
        'EditEmpresa',
        'EditUser',
        'ListEmpresa',
        'ListMultiCompanyUserCompany',
        'ListUser',
        'MultiCompanyDemo',
    ];

    /** Controllers that a non-administrator can use with a company selected. */
    private const RESTRICTED_CONTROLLERS = [
        'About',
        'Login',
        'MultiCompanyHome',
        'Root',
        'SelectCompany',
    ];

    /** Controllers that expose cross-company data even inside Edit/List pages. */
    private const RESTRICTED_DENIED_CONTROLLERS = [
        'EditAttachedFile',
        'ListAttachedFile',
    ];

    public function handle(): void
    {
        if (PHP_SAPI === 'cli' || false === PluginState::isInstalled()) {
            return;
        }

        $path = $this->relativePath();
        if (null === $path) {
            return;
        }

        if (str_starts_with($path, '/api')) {
            $this->handleApi();
            return;
        }

        if ($this->isExempt($path)) {
            $this->clearSelectionOnLogout($path);
            return;
        }

        CompanyContext::get();
        if (false === CompanyContext::isAuthenticated()) {
            return;
        }

        if (null !== CompanyContext::companyId()) {
            $this->checkSelectedCompanyPath($path);
            return;
        }

        if (CompanyContext::isAdmin() && $this->isAdminRecoveryPath($path)) {
            return;
        }

        $target = $this->isGetRequest() ? $path : '';
        $this->redirectToSelection($target);
    }

    public static function controllerFromPath(string $path): string
    {
        return SafeRedirect::controllerFromPath($path);
    }

    public static function isControllerAllowedForRestricted(string $controller): bool
    {
        if (in_array($controller, self::RESTRICTED_DENIED_CONTROLLERS, true)) {
            return false;
        }

        if (str_starts_with($controller, 'Edit') || str_starts_with($controller, 'List')) {
            return true;
        }

        return in_array($controller, self::RESTRICTED_CONTROLLERS, true);
    }

    public static function url(string $controller): string
    {
        $route = (string)Tools::config('route', '');

        return rtrim($route, '/') . '/' . ltrim($controller, '/');
    }

    private function checkSelectedCompanyPath(string $path): void
    {
        if (CompanyContext::isAdmin()) {
            return;
        }

        $controller = self::controllerFromPath($path);
        if (self::isControllerAllowedForRestricted($controller)) {
            return;
        }

        header('Location: ' . self::url('MultiCompanyHome') . '?denied=' . urlencode($controller));
        exit;
    }

    private function clearSelectionOnLogout(string $path): void
    {
        $action = (string)($_GET['action'] ?? $_POST['action'] ?? '');
        if ('/login' !== rtrim($path, '/') || 'logout' !== $action) {
            return;
        }

        setcookie(CompanyContext::COOKIE_NAME, '', [
            'expires' => time() - 3600,
            'path' => CompanyContext::cookiePath(),
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => $this->isSecure(),
        ]);
    }

    private function handleApi(): void
    {
        $token = (string)($_SERVER['HTTP_X_AUTH_TOKEN'] ?? $_SERVER['HTTP_TOKEN'] ?? '');
        if ('' === $token) {
            return;
        }

        $configKey = (string)Tools::config('api_key', '');
        if ('' !== $configKey && hash_equals($configKey, $token)) {
            return;
        }

        $apiKey = DbQuery::table('api_keys')
            ->select('nick,enabled')
            ->whereEq('apikey', $token)
            ->whereEq('enabled', true)
            ->first();
        if (empty($apiKey)) {
            return;
        }

        $user = DbQuery::table('users')
            ->select('nick,admin,enabled')
            ->whereEq('nick', $apiKey['nick'])
            ->first();
        if (empty($user) || !empty($user['admin'])) {
            return;
        }

        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode([
            'status' => 'error',
            'message' => Tools::trans('multicompany-api-restricted'),
        ]);
        exit;
    }

    private function isAdminRecoveryPath(string $path): bool
    {
        return in_array(self::controllerFromPath($path), self::ADMIN_RECOVERY_CONTROLLERS, true);
    }

    private function isExempt(string $path): bool
    {
        foreach (self::EXEMPT_PREFIXES as $prefix) {
            if (str_ends_with($prefix, '/')) {
                if (str_starts_with($path, $prefix)) {
                    return true;
                }
                continue;
            }

            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return true;
            }
        }

        return false;
    }

    private function isGetRequest(): bool
    {
        return strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET';
    }

    private function isSecure(): bool
    {
        return isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    }

    private function redirectToSelection(string $target): void
    {
        $url = self::url('SelectCompany');
        if ('' !== $target) {
            $url .= '?redirect=' . urlencode($target);
        }

        header('Location: ' . $url, true, 302);
        exit;
    }

    private function relativePath(): ?string
    {
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
        if ('' === $uri) {
            return null;
        }

        $path = (string)(parse_url($uri, PHP_URL_PATH) ?? '/');
        $route = rtrim((string)Tools::config('route', ''), '/');
        if ('' !== $route && ($path === $route || str_starts_with($path, $route . '/'))) {
            $path = substr($path, strlen($route));
        }

        return '/' . ltrim($path, '/');
    }
}
