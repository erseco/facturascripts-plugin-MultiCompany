<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

/**
 * Validates post-login destinations to prevent open redirects and loops.
 *
 * Only internal absolute paths are accepted. Navigation parameters (record
 * codes, tabs) are kept; actions and form tokens are dropped so a mutation is
 * never replayed. The caller decides whether the destination controller is
 * authorized for the current user, and the gate checks the record again.
 */
final class SafeRedirect
{
    public const DEFAULT_TARGET = 'MultiCompanyHome';

    /** One-off parameters that must never be replayed after the selection. */
    private const VOLATILE_PARAMETERS = ['action', 'multicompany_context', 'multireqtoken'];

    /** @param callable(string): bool $isControllerAllowed */
    public static function sanitize(string $target, callable $isControllerAllowed): string
    {
        $target = trim($target);
        if ('' === $target || strlen($target) > 2048) {
            return self::DEFAULT_TARGET;
        }

        // control characters, backslashes and scheme-relative URLs are never valid
        if (
            1 === preg_match('/[\x00-\x1f\x7f\\\\]/', $target)
            || 1 === preg_match('/%(00|09|0a|0d|7f)/i', $target)
            || str_starts_with($target, '//')
        ) {
            return self::DEFAULT_TARGET;
        }

        // reject anything with a scheme or a host
        $parts = parse_url($target);
        if (false === $parts || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user'])) {
            return self::DEFAULT_TARGET;
        }

        $path = $parts['path'] ?? '';
        if ('' === $path || $path[0] !== '/') {
            return self::DEFAULT_TARGET;
        }

        $controller = self::controllerFromPath($path);
        if ('' === $controller || false === $isControllerAllowed($controller)) {
            return self::DEFAULT_TARGET;
        }

        // never bounce back to the selection or login pages
        if (in_array($controller, ['SelectCompany', 'Login'], true)) {
            return self::DEFAULT_TARGET;
        }

        parse_str($parts['query'] ?? '', $parameters);
        foreach (self::VOLATILE_PARAMETERS as $name) {
            unset($parameters[$name]);
        }
        $query = http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);

        return $path . ('' === $query ? '' : '?' . $query);
    }

    public static function controllerFromPath(string $path): string
    {
        $path = (string)(parse_url($path, PHP_URL_PATH) ?? '');
        $path = trim($path, '/');
        if ('' === $path) {
            return 'Root';
        }

        return explode('/', $path)[0];
    }
}
