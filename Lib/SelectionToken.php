<?php

/**
 * This file is part of MultiCompany plugin for FacturaScripts.
 * Copyright (C) 2026 Ernesto Serrano <info@ernesto.es>
 * Licensed under the GNU Lesser General Public License, version 3 or later.
 */

namespace FacturaScripts\Plugins\MultiCompany\Lib;

/**
 * Signed token that records the company explicitly selected in a browser session.
 *
 * The token is stored in a session cookie and signed with the user's logkey,
 * which FacturaScripts rotates on every login and logout. That makes the token
 * useless after a new authentication session, so a permanently stored user
 * preference can never be mistaken for an explicit selection.
 */
final class SelectionToken
{
    public const MAX_AGE = 43200;
    public const VERSION = 'v1';

    public static function create(int $companyId, string $nick, string $logKey, ?int $now = null): string
    {
        $expires = ($now ?? time()) + self::MAX_AGE;
        $payload = self::VERSION . '|' . $companyId . '|' . $expires;

        return $payload . '|' . self::sign($payload, $nick, $logKey);
    }

    public static function validate(string $token, string $nick, string $logKey, ?int $now = null): ?int
    {
        $parts = explode('|', $token);
        if (count($parts) !== 4 || $parts[0] !== self::VERSION) {
            return null;
        }

        [$version, $companyId, $expires, $signature] = $parts;
        if ('' === $nick || '' === $logKey || (int)$expires < ($now ?? time())) {
            return null;
        }

        $payload = $version . '|' . $companyId . '|' . $expires;
        if (false === hash_equals(self::sign($payload, $nick, $logKey), $signature)) {
            return null;
        }

        return (int)$companyId > 0 ? (int)$companyId : null;
    }

    private static function sign(string $payload, string $nick, string $logKey): string
    {
        return hash_hmac('sha256', $payload . '|' . $nick, $logKey);
    }
}
