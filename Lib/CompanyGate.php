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

        self::detachUnattended($path);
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
            return;
        }

        if (CompanyContext::isAdmin() && $this->isAdminRecoveryPath($path)) {
            return;
        }

        // the demo login (registered only where the demo is installed) replaces the session
        // user and clears the selection itself, after checking its token and password
        $controller = self::controllerFromPath($path);
        if ('DemoLogin' === $controller && ControllerPolicy::PUBLIC === ControllerPolicy::policyFor($controller)) {
            return;
        }

        $query = (string)($_SERVER['QUERY_STRING'] ?? '');
        $this->redirectToSelection($this->isGetRequest() ? $path . ('' === $query ? '' : '?' . $query) : '');
    }

    /** The scheduled tasks (/cron or /Cron) never run in the company of the calling browser. */
    public static function detachUnattended(string $path): bool
    {
        if (0 !== strcasecmp(self::controllerFromPath($path), 'cron')) {
            return false;
        }

        CompanyContext::detach();
        return true;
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
        // after a save the page URL keeps ?action=save-ok while its forms post their own
        // action; most controllers run the posted one, a few read the URL: both must pass
        $actions = [$_POST['action'] ?? '', $_GET['action'] ?? ''];
        foreach ($actions as $action) {
            if (!is_string($action)) {
                self::deny();
            }
            if (!ActionPolicy::isAllowed($controller, $action, $method, $admin)) {
                self::deny('multicompany-action-unsupported');
            }
            $companyId = (int)CompanyContext::companyId();
            // the core reads these fields from the form first and the query string second
            if ('POST' === $method && ActionPolicy::spansOtherCompanies($action, $_POST + $_GET, $companyId)) {
                self::deny('multicompany-global-operation');
            }
        }

        $policy = ControllerPolicy::policyFor($controller);
        // shared pages also read company records the browser names (a fiscal year to search);
        // their own records have no company (a user's profile keeps its preferred one).
        // The query string and the form are checked apart: controllers read either one
        // first (get() and queryOrInput() prefer the query string, input() the form),
        // so a merged copy could check another value than the one the page uses.
        if (in_array($policy, [ControllerPolicy::COMPANY, ControllerPolicy::SHARED], true)) {
            foreach ([$_GET, $_POST] as $input) {
                // the action only lets a fiscal year code that does not exist yet through
                $input['action'] = $_POST['action'] ?? $_GET['action'] ?? '';
                if (ControllerPolicy::SHARED === $policy) {
                    unset($input['idempresa']);
                }
                if (!ActionPolicy::inputsBelongTo($input, (int)CompanyContext::companyId())) {
                    self::deny();
                }
            }
        }

        if (ControllerPolicy::COMPANY === $policy) {
            $companyId = (int)CompanyContext::companyId();
            $this->checkRecordOwnership($controller, $companyId);
            $this->checkSelectedRecords($controller, $companyId);
        }

        if (!$admin && in_array($controller, ['EditUser', 'EditUserTwoFactor'], true) && !$this->isOwnUserEdition()) {
            header('Location: ' . self::url('MultiCompanyHome') . '?denied=' . urlencode($controller));
            exit;
        }
    }

    /**
     * Some native actions load the requested record before the controller
     * extensions run (document HTML, ledger exports): check it here.
     */
    private function checkRecordOwnership(string $controller, int $companyId): void
    {
        $class = '\\FacturaScripts\\Dinamic\\Model\\' . substr($controller, 4);
        if (!str_starts_with($controller, 'Edit') || !class_exists($class)) {
            return;
        }

        foreach ([$_GET['code'] ?? '', $_POST['code'] ?? ''] as $code) {
            if ('' === $code || '0' === $code) {
                continue;
            }
            $record = new $class();
            if (!is_string($code) || !$record->load($code)) {
                self::deny();
            }
            try {
                CompanyWritePolicy::assertModelBelongsTo($record, $companyId);
            } catch (\FacturaScripts\Core\KernelException $exception) {
                $this->offerSwitchTo($record);
                self::deny();
            }
        }
    }

    /**
     * A record of another company the user is assigned to is opened with a link
     * (GET): instead of refusing it, ask to switch to that company and open it.
     * Mutations are never replayed and unassigned companies are not disclosed.
     *
     * @param mixed $record
     */
    private function offerSwitchTo($record): void
    {
        // only opening the record: an action (export, print, delete...) is never carried over
        if (
            false === $this->isGetRequest() || empty($_GET['code']) || false === empty($_POST)
            || isset($_GET['action'])
        ) {
            return;
        }

        $user = new \FacturaScripts\Dinamic\Model\User();
        if (false === $user->load((string)CompanyContext::nick())) {
            return;
        }

        foreach (CompanyAccessManager::authorizedCompanies($user) as $company) {
            $owner = (int)$company->idempresa;
            if ($owner === CompanyContext::companyId()) {
                continue;
            }
            try {
                CompanyWritePolicy::assertModelBelongsTo($record, $owner);
            } catch (\FacturaScripts\Core\KernelException $exception) {
                continue;
            }

            $target = (string)($_SERVER['REQUEST_URI'] ?? '');
            $route = rtrim((string)Tools::config('route', ''), '/');
            if ('' !== $route && str_starts_with($target, $route . '/')) {
                $target = substr($target, strlen($route));
            }
            header('Location: ' . self::url('SelectCompany') . '?switch-to=' . $owner
                . '&redirect=' . urlencode($target), true, 302);
            exit;
        }
    }

    /**
     * Rows selected in a list (codes[]) and the documents handed to the
     * native DocumentStitcher (model + codes) must belong to the company:
     * several native actions load them by code before any guard runs.
     */
    private function checkSelectedRecords(string $controller, int $companyId): void
    {
        $tab = $_POST['activetab'] ?? $_GET['activetab'] ?? $controller;
        $name = 'DocumentStitcher' === $controller
            ? ($_POST['model'] ?? $_GET['model'] ?? '')
            : preg_replace('/^(List|Edit)/', '', explode('-', is_string($tab) ? $tab : '')[0]);
        $class = '\\FacturaScripts\\Dinamic\\Model\\' . $name;
        if (!is_string($name) || 1 !== preg_match('/^[A-Za-z0-9_]+$/D', $name) || !class_exists($class)) {
            return;
        }

        $codes = [];
        foreach ([$_POST['codes'] ?? [], $_GET['codes'] ?? [], $_POST['newcodes'] ?? []] as $value) {
            $codes = array_merge($codes, is_array($value) ? $value : explode(',', (string)$value));
        }
        foreach ($codes as $code) {
            if (!is_scalar($code)) {
                self::deny();
            }
            $record = new $class();
            if ('' === (string)$code || !$record->load((string)$code)) {
                continue;
            }
            try {
                CompanyWritePolicy::assertModelBelongsTo($record, $companyId);
            } catch (\FacturaScripts\Core\KernelException $exception) {
                self::deny();
            }
        }
    }

    private static function deny(string $reason = 'multicompany-cross-company-denied'): void
    {
        $message = Tools::trans($reason);
        if (str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'text/html')) {
            self::renderPage(403, Tools::trans('access-denied'), $message, self::url('MultiCompanyHome'));
        }

        http_response_code(403);
        exit('Access denied: ' . $message);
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
        $target = SafeRedirect::sanitize($target, static fn (): bool => true);
        if (SafeRedirect::DEFAULT_TARGET !== $target) {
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
        header('Retry-After: 60');
        if ($this->isApiPath($path)) {
            http_response_code(503);
            header('Content-Type: application/json');
            echo json_encode([
                'status' => 'error',
                'message' => Tools::trans('multicompany-unavailable'),
            ]);
            exit;
        }

        self::renderPage(
            503,
            Tools::trans('multicompany-unavailable'),
            'context' === $reason
                ? Tools::trans('multicompany-unavailable-context')
                : Tools::trans('multicompany-unavailable-help'),
            self::url('login')
        );
    }

    /** Minimal standalone page: the gate runs before any controller or template. */
    private static function renderPage(int $status, string $title, string $message, string $link): void
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=UTF-8');
        $escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

        echo '<!doctype html><html lang="es"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex"><title>' . $escape($title) . '</title>'
            . '<style>body{font-family:system-ui,sans-serif;background:#f8f9fa;color:#212529;'
            . 'display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0}'
            . 'main{background:#fff;border-radius:.75rem;box-shadow:0 1rem 3rem rgba(0,0,0,.15);'
            . 'max-width:34rem;padding:2rem}h1{font-size:1.35rem;margin-top:0}'
            . 'a{color:#0d6efd}</style></head><body><main>'
            . '<h1>' . $escape($title) . '</h1><p>' . $escape($message) . '</p>'
            . '<p><a href="' . $escape($link) . '">' . $escape(Tools::trans('back')) . '</a></p>'
            . '</main></body></html>';
        exit;
    }
}
