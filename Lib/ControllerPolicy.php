<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

/**
 * Explicit authorization policy for controllers.
 *
 * A controller name is never trusted because it starts with Edit or List:
 * the controller must be classified here, through its model ownership, or by
 * a third-party plugin declaration.
 */
final class ControllerPolicy
{
    public const ADMIN = 'admin';
    public const COMPANY = 'company';
    public const PUBLIC = 'public';
    public const SHARED = 'shared';
    public const UNSUPPORTED = 'unsupported';

    /** Controllers that never expose company business data. */
    private const PUBLIC_CONTROLLERS = [
        'About', 'Deploy', 'Files', 'Login', 'MultiCompanyHome', 'Myfiles', 'Root',
        'SelectCompany', 'Updater',
    ];

    /** Administrative controllers: least privilege denies them to non-admins... */
    private const ADMIN_CONTROLLERS = [
        'AdminPlugins', 'CopyAsiento', 'CopyModel', 'CopyProducto', 'Cron', 'Dashboard',
        'EditApiKey', 'EditAttachedFile', 'EditCronJob', 'EditEmailNotification',
        'EditEmpresa', 'EditLogMessage', 'EditPageOption', 'EditRole', 'EditSettings',
        'ListApiKey', 'ListAttachedFile', 'ListCronJob', 'ListEmailNotification', 'ListEmpresa',
        'ListLogMessage', 'ListPageOption', 'ListRole', 'ListSettings', 'ListUser', 'MegaSearch',
        'SendMail',
    ];

    /**
     * Native controllers without an Edit/List model name that work on company
     * records: the gate checks the records they receive (DocumentStitcher: model + codes).
     */
    private const COMPANY_CONTROLLERS = ['DocumentStitcher'];

    /** ...except these ones, which rely on the native ownership rules (own user only). */
    private const SELF_SERVICE_CONTROLLERS = ['EditUser', 'EditUserTwoFactor'];

    /** @var array<string, string> */
    private static $registered = [];

    public static function isAdministrativeUi(string $controller): bool
    {
        $controller = self::normalize($controller);

        return in_array($controller, self::ADMIN_CONTROLLERS, true)
            || in_array($controller, self::SELF_SERVICE_CONTROLLERS, true);
    }

    public static function isAllowedForRestricted(string $controller): bool
    {
        return in_array(self::policyFor($controller), [self::COMPANY, self::PUBLIC, self::SHARED], true);
    }

    public static function normalize(string $controller): string
    {
        $controller = (string)(parse_url($controller, PHP_URL_PATH) ?? $controller);
        $controller = trim($controller, '/');
        if ('' === $controller) {
            return 'Root';
        }

        return explode('/', $controller)[0];
    }

    public static function policyFor(string $controller): string
    {
        $controller = self::normalize($controller);

        if (isset(self::$registered[$controller])) {
            return self::$registered[$controller];
        }

        if (in_array($controller, self::PUBLIC_CONTROLLERS, true)) {
            return self::PUBLIC;
        }

        if (in_array($controller, self::SELF_SERVICE_CONTROLLERS, true)) {
            return self::SHARED;
        }

        if (in_array($controller, self::ADMIN_CONTROLLERS, true)) {
            return self::ADMIN;
        }

        if (in_array($controller, self::COMPANY_CONTROLLERS, true)) {
            return self::COMPANY;
        }

        $declared = self::declarations();
        if (isset($declared[$controller])) {
            return $declared[$controller];
        }

        // EditFoo and ListFoo follow the ownership of Foo when every view they show is scoped
        if (preg_match('/^(Edit|List)([A-Za-z0-9_]+)$/D', $controller, $matches) && self::scopesItsViews($controller)) {
            switch (OwnershipRegistry::forModel($matches[2])) {
                case OwnershipRegistry::DIRECT:
                case OwnershipRegistry::INDIRECT:
                    return self::COMPANY;

                case OwnershipRegistry::SHARED:
                    return self::SHARED;

                case OwnershipRegistry::ADMIN:
                    return self::ADMIN;
            }
        }

        return self::UNSUPPORTED;
    }

    /** A core page, or a plugin page built on the native list or edit controller. */
    private static function scopesItsViews(string $controller): bool
    {
        if (is_file(FS_FOLDER . '/Core/Controller/' . $controller . '.php')) {
            return true;
        }

        $class = '\\FacturaScripts\\Dinamic\\Controller\\' . $controller;
        return class_exists($class) && (
            is_subclass_of($class, \FacturaScripts\Core\Lib\ExtendedController\ListController::class)
            || is_subclass_of($class, \FacturaScripts\Core\Lib\ExtendedController\EditController::class)
        );
    }

    public static function register(string $controller, string $policy): void
    {
        if (false === self::isValidPolicy($policy)) {
            return;
        }

        self::$registered[self::normalize($controller)] = $policy;
    }

    /**
     * Policies that plugins declare for their own controllers. An invalid or
     * contradicting declaration makes the page unsupported: it never falls back
     * to the inference from its name. Core controllers keep their policy.
     *
     * @return array<string, string>
     */
    private static function declarations(): array
    {
        $declared = [];
        foreach (PluginDeclarations::get('controllers') as $controller => $policy) {
            if (false === is_string($controller) || is_file(FS_FOLDER . '/Core/Controller/' . $controller . '.php')) {
                continue;
            }
            $declared[self::normalize($controller)] = is_string($policy) && self::isValidPolicy($policy)
                ? $policy : self::UNSUPPORTED;
        }

        return $declared;
    }

    private static function isValidPolicy(string $policy): bool
    {
        return in_array($policy, [
            self::ADMIN, self::COMPANY, self::PUBLIC, self::SHARED, self::UNSUPPORTED,
        ], true);
    }
}
