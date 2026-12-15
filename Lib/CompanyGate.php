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
 * session, applies the explicit controller policy to restricted users, and
 * fails closed when the authorization storage cannot be trusted. API access
 * for non-administrator keys is refused because the core API has no company
 * context parameter.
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

    /** Paths that stay available when the authorization storage is unavailable. */
    private const MAINTENANCE_PREFIXES = [
        '/Core/Assets/',
        '/Dinamic/Assets/',
        '/MyFiles/',
        '/Plugins/',
        '/cron',
        '/deploy',
        '/login',
        '/node_modules/',
        '/Updater',
    ];

    /** Controllers an administrator can use before selecting a company. */
    private const ADMIN_RECOVERY_CONTROLLERS = [
        'AdminPlugins',
        'EditEmpresa',
        'EditUser',
        'ListEmpresa',
        'ListUser',
        'MultiCompanyDemo',
    ];

    public function handle(): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }

        $path = $this->relativePath();
        if (null === $path) {
            return;
        }

        if (PluginState::status() !== PluginState::READY) {
            $this->handleUnavailableStorage($path);
            return;
        }

        if ($this->isApiPath($path)) {
            $this->handleApi();
            return;
        }

        if ($this->isExempt($path)) {
            $this->clearSelectionOnLogout($path);
            return;
        }

        CompanyContext::get();
        if (null !== CompanyContext::failure()) {
            $this->respondUnavailable('context', $this->relativePath() ?? '');
            return;
        }

        if (false === CompanyContext::isAuthenticated()) {
            return;
        }

        if (CompanyContext::hasSelection()) {
            $this->checkSelectedCompanyPath($path);
            FormContextInjector::start();
            return;
        }

        if (CompanyContext::isAdmin() && $this->isAdminRecoveryPath($path)) {
            return;
        }

        $this->redirectToSelection($this->isGetRequest() ? $path : '');
    }

    public static function controllerFromPath(string $path): string
    {
        return SafeRedirect::controllerFromPath($path);
    }

    public static function isControllerAllowedForRestricted(string $controller): bool
    {
        return ControllerPolicy::isAllowedForRestricted($controller);
    }

    public static function url(string $controller): string
    {
        $route = (string)Tools::config('route', '');

        return rtrim($route, '/') . '/' . ltrim($controller, '/');
    }

    private function checkSelectedCompanyPath(string $path): void
    {
        $controller = self::controllerFromPath($path);
        $admin = CompanyContext::isAdmin();
        if (!$admin && !ControllerPolicy::isAllowedForRestricted($controller)) {
            header('Location: ' . self::url('MultiCompanyHome') . '?denied=' . urlencode($controller));
            exit;
        }

        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $action = $_POST['action'] ?? $_GET['action'] ?? '';
        if (!is_string($action) || (isset($_GET['action']) && $_GET['action'] !== $action)) {
            self::deny();
        }

        $policy = ControllerPolicy::policyFor($controller);
        $business = ControllerPolicy::COMPANY === $policy;
        if (in_array($controller, ['EditCliente', 'EditProducto', 'ListProducto'], true)) {
            // These native screens include global credit risk or stock totals.
            self::deny();
        }
        if (($business || !$admin) && !ActionPolicy::isAllowed($controller, $action, $method)) {
            self::deny();
        }

        if (
            ($business || ControllerPolicy::SHARED === $policy) && 'POST' === $method
            && !CompanyWritePolicy::hasValidFormContext()
        ) {
            self::deny();
        }

        if ('GET' === $method && 'export' === $action && $business) {
            if (empty($_GET['code']) || ($_GET['option'] ?? '') !== 'PDF' || isset($_GET['idformat'])) {
                self::deny();
            }
        }

        // Document HTML views and ledger exports can run before loadData extensions.
        if ($business && str_starts_with($controller, 'Edit')) {
            $class = '\\FacturaScripts\\Dinamic\\Model\\' . substr($controller, 4);
            if (
                is_subclass_of($class, \FacturaScripts\Core\Model\Base\BusinessDocument::class)
                && empty($_GET['code']) && empty($_POST['code'])
            ) {
                $document = new $class();
                if (null === $document->codalmacen || null === $document->codpago) {
                    http_response_code(422);
                    exit(Tools::trans('multicompany-missing-defaults'));
                }
            }
            foreach ([$_GET['code'] ?? '', $_POST['code'] ?? ''] as $code) {
                if ('' === $code || '0' === $code) {
                    continue;
                }
                if (!is_string($code) || !class_exists($class)) {
                    self::deny();
                }
                $record = new $class();
                if (!$record->load($code)) {
                    self::deny();
                }
                try {
                    CompanyWritePolicy::assertModelBelongsTo($record, CompanyContext::companyId());
                } catch (\FacturaScripts\Core\KernelException $exception) {
                    self::deny();
                }
            }
        }

        if ($admin) {
            return;
        }

        if (in_array($controller, ['EditUser', 'EditUserTwoFactor'], true) && false === $this->isOwnUserEdition()) {
            header('Location: ' . self::url('MultiCompanyHome') . '?denied=' . urlencode($controller));
            exit;
        }
    }

    private static function deny(): void
    {
        http_response_code(403);
        exit('Access denied');
    }

    private function isOwnUserEdition(): bool
    {
        $code = (string)($_POST['code'] ?? $_GET['code'] ?? '');
        if ('' === $code) {
            return true;
        }

        return $code === (string)CompanyContext::nick();
    }

    private function clearSelectionOnLogout(string $path): void
    {
        $action = (string)($_GET['action'] ?? $_POST['action'] ?? '');
        if ('/login' !== rtrim($path, '/') || 'logout' !== $action) {
            return;
        }

        CompanyContext::clearCookie($this->isSecure());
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

    private function handleUnavailableStorage(string $path): void
    {
        if ($this->isMaintenancePath($path)) {
            $this->clearSelectionOnLogout($path);
            return;
        }

        CompanyContext::get();
        if (null !== CompanyContext::failure()) {
            $this->respondUnavailable('context', $this->relativePath() ?? '');
            return;
        }

        if (CompanyContext::isAdmin() && $this->isAdminRecoveryPath($path)) {
            return;
        }

        $this->respondUnavailable(PluginState::status(), $path);
    }

    private function isAdminRecoveryPath(string $path): bool
    {
        $controller = self::controllerFromPath($path);
        if ('MultiCompanyDemo' === $controller) {
            return (bool)Tools::settings('MultiCompany', 'demo_enabled', false);
        }

        return in_array($controller, self::ADMIN_RECOVERY_CONTROLLERS, true);
    }

    private function isApiPath(string $path): bool
    {
        return $path === '/api' || str_starts_with($path, '/api/');
    }

    private function isExempt(string $path): bool
    {
        return $this->matchesPrefixes($path, self::EXEMPT_PREFIXES);
    }

    private function isGetRequest(): bool
    {
        return strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET';
    }

    private function isMaintenancePath(string $path): bool
    {
        return $this->matchesPrefixes($path, self::MAINTENANCE_PREFIXES);
    }

    private function isSecure(): bool
    {
        return isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    }

    private function matchesPrefixes(string $path, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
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

    private function respondUnavailable(string $reason, string $path = ''): void
    {
        http_response_code(503);
        header('Retry-After: 60');
        header('Content-Type: text/html; charset=UTF-8');

        if ($this->isApiPath($path)) {
            header('Content-Type: application/json');
            echo json_encode([
                'status' => 'error',
                'message' => Tools::trans('multicompany-unavailable'),
            ]);
            exit;
        }

        $title = htmlspecialchars(Tools::trans('multicompany-unavailable'), ENT_QUOTES, 'UTF-8');
        $help = htmlspecialchars(
            'context' === $reason
                ? Tools::trans('multicompany-unavailable-context')
                : Tools::trans('multicompany-unavailable-help'),
            ENT_QUOTES,
            'UTF-8'
        );
        $login = htmlspecialchars(self::url('login'), ENT_QUOTES, 'UTF-8');
        $deploy = htmlspecialchars(self::url('deploy'), ENT_QUOTES, 'UTF-8');

        echo '<!doctype html><html lang="es"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex"><title>' . $title . '</title>'
            . '<style>body{font-family:system-ui,sans-serif;background:#f8f9fa;color:#212529;'
            . 'display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0}'
            . 'main{background:#fff;border-radius:.75rem;box-shadow:0 1rem 3rem rgba(0,0,0,.15);'
            . 'max-width:34rem;padding:2rem}h1{font-size:1.35rem;margin-top:0}'
            . 'a{color:#0d6efd}</style></head><body><main>'
            . '<h1>' . $title . '</h1><p>' . $help . '</p>'
            . '<p><a href="' . $login . '">Login</a> &middot; <a href="' . $deploy . '">Deploy</a></p>'
            . '</main></body></html>';
        exit;
    }
}
